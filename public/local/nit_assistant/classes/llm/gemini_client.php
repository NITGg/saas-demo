<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_nit_assistant\llm;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;

/**
 * Gemini through the Gemini Developer API (streamGenerateContent), on Moodle's own
 * HTTP client so the site's proxy and blocked-host settings apply.
 *
 * - Streams every call: the response is parsed as it is written to the sink.
 * - The reply's parts are replayed untouched inside a turn, because Gemini wants its
 *   thought signatures back with the tool calls they came with.
 * - Prompt caching is implicit on Google's side; nothing is sent for it.
 *
 * @package    local_nit_assistant
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class gemini_client implements client {
    /** API root. */
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';
    /** Statuses worth one more try. */
    private const RETRY = [429, 500, 503];
    /** Finish reasons that mean Google declined to answer. */
    private const REFUSALS = ['SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII'];

    /** @var ClientInterface */
    private ClientInterface $http;

    /**
     * Constructor.
     *
     * @param string $apikey the academy's Gemini key
     * @param float $timeout seconds without data before a call is cut (the turn has its own overall limit)
     * @param ClientInterface|null $http tests pass a mock (network only)
     */
    public function __construct(
        /** @var string */
        #[\SensitiveParameter]
        private string $apikey,
        float $timeout = 30.0,
        ?ClientInterface $http = null,
    ) {
        $this->http = $http ?? new \core\http_client([
            'timeout' => max(120.0, $timeout * 2), 'read_timeout' => $timeout, 'connect_timeout' => 10,
        ]);
    }

    /**
     * {@inheritDoc}
     */
    public function call(array $request, ?callable $ontext = null): result {
        $model = (string) $request['model'];
        $reply = (object) [
            'text' => '', 'parts' => [], 'finish' => null, 'blocked' => null, 'usage' => null, 'model' => $model,
        ];
        try {
            $this->stream($model, self::body($request), $reply, $ontext);
        } catch (\Throwable $e) {
            throw self::error(get_class($e) . ': ' . $e->getMessage());
        }

        $calls = [];
        foreach ($reply->parts as $i => $part) {
            if (!isset($part->functionCall)) {
                continue;
            }
            // The id is optional in the API; the runtime needs one to pair the result with its call.
            $part->functionCall->id ??= 'call_' . $i;
            $input = json_decode(json_encode($part->functionCall->args ?? []), true);
            $calls[] = ['id' => $part->functionCall->id, 'name' => $part->functionCall->name, 'input' => $input];
        }

        $stop = self::stop($reply->finish, $reply->blocked, (bool) $calls);
        if ($stop === result::OTHER && ($reply->finish === null || ($reply->text === '' && !$calls))) {
            // Cut off, or ended without an answer (a malformed tool call…): an error, not an empty reply.
            throw self::error('Gemini ended without an answer: ' . ($reply->finish ?? 'connection closed early'));
        }
        $u = $reply->usage;
        $cached = (int) ($u->cachedContentTokenCount ?? 0);
        return new result(
            $reply->text,
            $calls,
            $stop,
            new usage(
                // The prompt count includes the cached tokens; ours keeps them apart.
                max(0, (int) ($u->promptTokenCount ?? 0) - $cached) + (int) ($u->toolUsePromptTokenCount ?? 0),
                // Thinking is billed as output.
                (int) ($u->candidatesTokenCount ?? 0) + (int) ($u->thoughtsTokenCount ?? 0),
                $cached,
            ),
            $reply->model,
            $reply->parts,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function estimate_input_tokens(array $request): int {
        // Same rough rule as the Anthropic client: 3.5 characters per token, settled with the real usage.
        $chars = strlen($request['system'] ?? '') + strlen($request['volatile'] ?? '')
            + strlen(json_encode($request['tools'] ?? []));
        foreach ($request['messages'] as $m) {
            $chars += $m['role'] === 'tool_results' ? strlen(json_encode($m['results'])) : strlen($m['text'] ?? '');
            if (!empty($m['raw'])) {
                $chars += strlen(json_encode($m['raw']));
            }
        }
        return (int) ceil($chars / 3.5) + 50;
    }

    /**
     * Send the request and read the reply as it arrives.
     *
     * @param string $model
     * @param array $body
     * @param \stdClass $reply filled in
     * @param callable|null $ontext
     * @return void
     */
    private function stream(string $model, array $body, \stdClass $reply, ?callable $ontext): void {
        for ($try = 1;; $try++) {
            $buffer = '';
            $received = '';
            $sink = FnStream::decorate(Utils::streamFor(''), [
                'write' => static function (string $data) use (&$buffer, &$received, $reply, $ontext): int {
                    $received = substr($received . $data, 0, 2000); // Enough for an error message.
                    $buffer .= $data;
                    // Only whole lines: a chunk may end anywhere, even inside an Arabic letter.
                    while (($end = strpos($buffer, "\n")) !== false) {
                        self::line(substr($buffer, 0, $end), $reply, $ontext);
                        $buffer = substr($buffer, $end + 1);
                    }
                    return strlen($data);
                },
            ]);
            $response = $this->http->request('POST', self::BASE . rawurlencode($model) . ':streamGenerateContent?alt=sse', [
                'headers' => ['x-goog-api-key' => $this->apikey],
                'json' => $body,
                'sink' => $sink,
                'http_errors' => false,
            ]);
            $status = $response->getStatusCode();
            if ($status === 200) {
                self::line($buffer, $reply, $ontext); // A last line without a line break.
                return;
            }
            if ($try > 1 || !in_array($status, self::RETRY, true)) {
                $error = json_decode($received);
                throw new \RuntimeException("HTTP {$status}: " . ($error->error->message ?? $received));
            }
            usleep(500000);
        }
    }

    /**
     * One line of the event stream.
     *
     * @param string $line
     * @param \stdClass $reply
     * @param callable|null $ontext
     * @return void
     */
    private static function line(string $line, \stdClass $reply, ?callable $ontext): void {
        if (!str_starts_with($line, 'data:')) {
            return;
        }
        // Objects, not arrays: an empty "args": {} must be replayed as {}.
        $event = json_decode(trim(substr($line, 5)));
        if (!$event instanceof \stdClass) {
            return;
        }
        if (isset($event->error)) {
            throw new \RuntimeException($event->error->message ?? 'error in the stream');
        }
        $reply->usage = $event->usageMetadata ?? $reply->usage;
        $reply->model = $event->modelVersion ?? $reply->model;
        $reply->blocked = $event->promptFeedback->blockReason ?? $reply->blocked;
        $candidate = $event->candidates[0] ?? null;
        $reply->finish = $candidate->finishReason ?? $reply->finish;
        foreach ($candidate->content->parts ?? [] as $part) {
            $reply->parts[] = $part;
            if (($part->text ?? '') !== '' && empty($part->thought)) {
                $reply->text .= $part->text;
                if ($ontext) {
                    $ontext($part->text);
                }
            }
        }
    }

    /**
     * Google's finish reason → ours. Tool calls end with a plain STOP.
     *
     * @param string|null $finish
     * @param string|null $blocked why the prompt itself was refused
     * @param bool $hascalls
     * @return string
     */
    private static function stop(?string $finish, ?string $blocked, bool $hascalls): string {
        return match (true) {
            $blocked !== null, in_array($finish, self::REFUSALS, true) => result::REFUSAL,
            $finish === 'MAX_TOKENS' => result::MAX_TOKENS,
            $finish === 'STOP' => $hascalls ? result::TOOL_USE : result::END,
            default => result::OTHER,
        };
    }

    /**
     * The exception the runtime expects, with the detail for admins only.
     *
     * @param string $detail
     * @return \moodle_exception
     */
    private static function error(string $detail): \moodle_exception {
        return new \moodle_exception('error_model', 'local_nit_assistant', '', null, $detail);
    }

    /**
     * Our request → Gemini's.
     *
     * @param array $request
     * @return array
     */
    private static function body(array $request): array {
        $system = [['text' => (string) $request['system']]];
        if (!empty($request['volatile'])) {
            $system[] = ['text' => (string) $request['volatile']];
        }
        $body = [
            'systemInstruction' => ['parts' => $system],
            'contents' => self::contents($request['messages']),
            'generationConfig' => ['maxOutputTokens' => (int) $request['maxtokens']],
        ];
        if (!empty($request['effort'])) {
            $body['generationConfig']['thinkingConfig'] = ['thinkingLevel' => $request['effort']];
        }
        if (!empty($request['tools'])) {
            $body['tools'] = [['functionDeclarations' => array_map(static fn(array $t): array => [
                'name' => $t['name'],
                'description' => $t['description'],
                'parametersJsonSchema' => $t['schema'],
            ], $request['tools'])]];
        }
        return $body;
    }

    /**
     * Our message list → Gemini's. A tool result names its function, which ours knows only by the call's id.
     *
     * @param array $messages
     * @return array
     */
    private static function contents(array $messages): array {
        $names = [];
        $contents = [];
        foreach ($messages as $m) {
            if ($m['role'] === 'tool_results') {
                $contents[] = ['role' => 'user', 'parts' => array_map(static fn(array $r): array => ['functionResponse' => [
                    'id' => $r['id'],
                    'name' => $names[$r['id']] ?? '',
                    'response' => [
                        empty($r['iserror']) ? 'output' : 'error' => json_decode((string) $r['content']) ?? (string) $r['content'],
                    ],
                ]], $m['results'])];
                continue;
            }
            foreach ($m['raw'] ?? [] as $part) {
                if (isset($part->functionCall)) {
                    $names[$part->functionCall->id] = $part->functionCall->name;
                }
            }
            $contents[] = $m['role'] === 'user'
                ? ['role' => 'user', 'parts' => [['text' => (string) $m['text']]]]
                : ['role' => 'model', 'parts' => !empty($m['raw']) ? $m['raw'] : [['text' => (string) $m['text'] ?: '…']]];
        }
        return $contents;
    }
}
