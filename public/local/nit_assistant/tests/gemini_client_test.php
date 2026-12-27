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

namespace local_nit_assistant;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use local_nit_assistant\llm\gemini_client;
use local_nit_assistant\llm\result;

/**
 * The Gemini client against canned streams in the shape the API answered on 2026-12-27
 * (only the network is mocked).
 *
 * @package    local_nit_assistant
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_nit_assistant\llm\gemini_client::class)]
final class gemini_client_test extends \basic_testcase {
    /** @var array Requests the mock received. */
    private array $sent = [];

    /**
     * A client whose HTTP layer returns $responses in order.
     *
     * @param Response[] $responses
     * @return gemini_client
     */
    private function client(array $responses): gemini_client {
        $this->sent = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));
        return new gemini_client('AQ.test', 10.0, new GuzzleClient(['handler' => $stack]));
    }

    /**
     * One event of the stream.
     *
     * @param array $parts
     * @param string|null $finish
     * @param array $usage
     * @return array
     */
    private static function event(array $parts, ?string $finish = null, array $usage = []): array {
        return [
            'candidates' => [['content' => ['parts' => $parts, 'role' => 'model'], 'index' => 0]
                + ($finish ? ['finishReason' => $finish] : [])],
            'usageMetadata' => $usage + ['promptTokenCount' => 105, 'candidatesTokenCount' => 26],
            'modelVersion' => 'gemini-3.8-flash',
        ];
    }

    /**
     * Server-sent events as the API streams them.
     *
     * @param array $events
     * @return Response
     */
    private static function sse(array $events): Response {
        $body = implode('', array_map(static fn(array $e): string => 'data: ' . json_encode($e) . "\r\n\r\n", $events));
        return new Response(200, ['Content-Type' => 'text/event-stream'], $body);
    }

    /**
     * A reply that looks up two things at once; the second tool takes no input.
     *
     * @return Response
     */
    private static function two_calls(): Response {
        return self::sse([
            self::event([['functionCall' => ['name' => 'find', 'args' => ['q' => 'Arabic'], 'id' => 'call_1'],
                'thoughtSignature' => 'c2ln']]),
            self::event([['functionCall' => ['name' => 'list_packages', 'args' => new \stdClass(), 'id' => 'call_2']]]),
            self::event([['text' => '']], 'STOP'),
        ]);
    }

    /**
     * A request in the runtime's shape.
     *
     * @return array
     */
    private static function request(): array {
        return [
            'model' => 'gemini-3.8-flash', 'system' => 'You are the assistant.', 'volatile' => 'Current date: 2026-12-27',
            'messages' => [['role' => 'user', 'text' => 'Do you teach Arabic?']],
            'tools' => [['name' => 'find', 'description' => 'Find courses', 'schema' => ['type' => 'object',
                'properties' => ['q' => ['type' => 'string']], 'required' => ['q'], 'additionalProperties' => false]]],
            'maxtokens' => 1500, 'effort' => 'low',
        ];
    }

    public function test_a_streamed_reply_becomes_text_usage_and_model(): void {
        $streamed = [];
        $res = $this->client([self::sse([
            self::event([['text' => 'thinking aloud', 'thought' => true], ['text' => 'أهلًا ']]),
            self::event([['text' => 'بك']]),
            self::event([['text' => '', 'thoughtSignature' => 'c2ln']], 'STOP', ['promptTokenCount' => 920,
                'cachedContentTokenCount' => 800, 'candidatesTokenCount' => 30, 'thoughtsTokenCount' => 12]),
        ])])->call(self::request(), function (string $d) use (&$streamed): void {
            $streamed[] = $d;
        });
        $this->assertSame(['أهلًا ', 'بك'], $streamed, 'thoughts are never shown');
        $this->assertSame('أهلًا بك', $res->text);
        $this->assertSame(result::END, $res->stopreason);
        $this->assertSame([], $res->toolcalls);
        $this->assertSame(120, $res->usage->input, 'cached tokens are counted apart');
        $this->assertSame(800, $res->usage->cacheread);
        $this->assertSame(42, $res->usage->output, 'thinking is billed as output');
        $this->assertSame('gemini-3.8-flash', $res->model);
    }

    public function test_tool_calls_are_replayed_with_their_signature_and_paired_with_their_results(): void {
        $client = $this->client([self::two_calls(), self::two_calls()]);
        $res = $client->call(self::request());
        $this->assertSame(result::TOOL_USE, $res->stopreason);
        $this->assertSame([
            ['id' => 'call_1', 'name' => 'find', 'input' => ['q' => 'Arabic']],
            ['id' => 'call_2', 'name' => 'list_packages', 'input' => []],
        ], $res->toolcalls);

        $next = self::request();
        $next['messages'][] = ['role' => 'assistant', 'text' => $res->text, 'raw' => $res->raw];
        $next['messages'][] = ['role' => 'tool_results', 'results' => [
            ['id' => 'call_1', 'content' => '{"ok":true}', 'iserror' => false],
            ['id' => 'call_2', 'content' => '{"ok":false}', 'iserror' => true],
        ]];
        $client->call($next);
        $contents = json_decode((string) $this->sent[1]['request']->getBody())->contents;
        $this->assertSame(['user', 'model', 'user'], array_column($contents, 'role'));
        $this->assertSame('c2ln', $contents[1]->parts[0]->thoughtSignature);
        $this->assertInstanceOf(\stdClass::class, $contents[1]->parts[1]->functionCall->args, 'input goes back as {} not []');
        $this->assertEquals((object) ['id' => 'call_1', 'name' => 'find',
            'response' => (object) ['output' => (object) ['ok' => true]]], $contents[2]->parts[0]->functionResponse);
        $this->assertEquals((object) ['id' => 'call_2', 'name' => 'list_packages',
            'response' => (object) ['error' => (object) ['ok' => false]]], $contents[2]->parts[1]->functionResponse);
    }

    public function test_a_call_without_an_id_still_finds_its_result(): void {
        $noid = self::sse([self::event([['functionCall' => ['name' => 'find', 'args' => ['q' => 'x']]]], 'STOP')]);
        $client = $this->client([$noid, self::two_calls()]);
        $res = $client->call(self::request());
        $id = $res->toolcalls[0]['id'];
        $this->assertNotEmpty($id);

        $next = self::request();
        $next['messages'][] = ['role' => 'assistant', 'text' => '', 'raw' => $res->raw];
        $next['messages'][] = ['role' => 'tool_results', 'results' => [['id' => $id, 'content' => '{}', 'iserror' => false]]];
        $client->call($next);
        $contents = json_decode((string) $this->sent[1]['request']->getBody())->contents;
        $this->assertSame('find', $contents[2]->parts[0]->functionResponse->name);
    }

    public function test_the_request_carries_the_key_in_a_header_and_the_prompt_tools_and_limits(): void {
        $this->client([self::two_calls()])->call(self::request());
        $req = $this->sent[0]['request'];
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:streamGenerateContent?alt=sse',
            (string) $req->getUri(), 'the key is never in the address');
        $this->assertSame('AQ.test', $req->getHeaderLine('x-goog-api-key'));
        $body = json_decode((string) $req->getBody(), true);
        $this->assertSame([['text' => 'You are the assistant.'], ['text' => 'Current date: 2026-12-27']],
            $body['systemInstruction']['parts']);
        $this->assertSame(['maxOutputTokens' => 1500, 'thinkingConfig' => ['thinkingLevel' => 'low']], $body['generationConfig']);
        $tool = $body['tools'][0]['functionDeclarations'][0];
        $this->assertSame('find', $tool['name']);
        $this->assertSame(['q'], $tool['parametersJsonSchema']['required']);
    }

    public function test_refusals_and_the_output_limit_are_told_apart(): void {
        $blocked = self::sse([['promptFeedback' => ['blockReason' => 'SAFETY'], 'usageMetadata' => ['promptTokenCount' => 9]]]);
        $this->assertSame(result::REFUSAL, $this->client([$blocked])->call(self::request())->stopreason);
        $unsafe = self::sse([self::event([['text' => 'I']], 'SAFETY')]);
        $this->assertSame(result::REFUSAL, $this->client([$unsafe])->call(self::request())->stopreason);
        $long = self::sse([self::event([['functionCall' => ['name' => 'find', 'args' => ['q' => 'x']]]], 'MAX_TOKENS')]);
        $this->assertSame(result::MAX_TOKENS, $this->client([$long])->call(self::request())->stopreason);
    }

    /**
     * Streams that end without a usable answer.
     *
     * @return array
     */
    public static function broken_streams(): array {
        return [
            'connection closed early' => [[self::event([['text' => 'Hel']])]],
            'malformed tool call' => [[self::event([], 'MALFORMED_FUNCTION_CALL')]],
            'error inside the stream' => [[['error' => ['code' => 503, 'message' => 'overloaded']]]],
            'nothing at all' => [[]],
        ];
    }

    /**
     * They are errors, not empty replies.
     *
     * @param array $events
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('broken_streams')]
    public function test_a_broken_stream_is_an_error(array $events): void {
        $this->expectException(\moodle_exception::class);
        $this->client([self::sse($events)])->call(self::request());
    }

    public function test_a_busy_api_is_tried_once_more_and_a_bad_key_is_reported(): void {
        $busy = static fn(): Response => new Response(503, [], '{"error": {"code": 503, "message": "overloaded"}}');
        $res = $this->client([$busy(), self::two_calls()])->call(self::request());
        $this->assertCount(2, $res->toolcalls);

        $badkey = new Response(400, [], "{\n\"error\": {\"message\": \"API key not valid\"}\n}");
        foreach ([[$busy(), $busy()], [$badkey]] as $responses) {
            try {
                $this->client($responses)->call(self::request());
                $this->fail('expected an error');
            } catch (\moodle_exception $e) {
                $this->assertSame('error_model', $e->errorcode);
                $this->assertStringContainsString(count($responses) === 2 ? 'HTTP 503' : 'API key not valid', $e->debuginfo);
                $this->assertStringNotContainsString('AQ.test', $e->debuginfo);
            }
            $this->assertCount(count($responses), $this->sent);
        }
    }

    public function test_input_estimate_grows_with_the_conversation(): void {
        $c = $this->client([]);
        $small = $c->estimate_input_tokens(['system' => 'x', 'messages' => [['role' => 'user', 'text' => 'hi']]]);
        $big = $c->estimate_input_tokens(['system' => 'x', 'messages' => [['role' => 'user', 'text' => str_repeat('a', 3500)]]]);
        $this->assertGreaterThan($small + 900, $big);
    }
}
