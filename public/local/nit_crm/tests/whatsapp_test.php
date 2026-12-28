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

namespace local_nit_crm;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use local_nit_assistant\whatsapp\cloud;

/**
 * WhatsApp templates (Meta's answers are faked; nothing leaves the site).
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_nit_crm\whatsapp
 * @covers     \local_nit_crm\external\whatsapp
 */
final class whatsapp_test extends \advanced_testcase {
    /** @var array requests made to Meta */
    private array $requests = [];

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('wa_phonenumberid', '1234567890', 'local_nit_assistant');
        set_config('wa_token', 'test-token', 'local_nit_assistant');
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], '{"messages":[{"id":"wamid.1"}]}')]));
        $stack->push(Middleware::history($this->requests));
        \core\di::set(cloud::class, new cloud(cloud::config(), new \GuzzleHttp\Client(['handler' => $stack])));
    }

    public function test_only_a_learner_who_agreed_is_written_to(): void {
        $learner = $this->getDataGenerator()->create_user(['phone1' => '010 0123 4567']);
        $this->assertSame(['status' => 'noconsent'], external\whatsapp::execute((int) $learner->id, 'hello_world'));
        $this->assertCount(0, $this->requests);

        set_user_preference(whatsapp::PREF_CONSENT, 1, $learner->id);
        $this->assertSame(['status' => 'sent'], external\whatsapp::execute((int) $learner->id, 'hello_world'));
        $body = json_decode((string) $this->requests[0]['request']->getBody(), true);
        $this->assertSame('201001234567', $body['to']);
        $this->assertSame(['name' => 'hello_world', 'language' => ['code' => 'en_US']], $body['template']);
    }

    public function test_the_template_goes_in_the_learners_language(): void {
        set_config('whatsapptemplates', 'reminder:en, reminder:ar', 'local_nit_crm');
        $learner = $this->getDataGenerator()->create_user(['phone1' => '+4915112345678']);
        $learner->lang = 'ar';
        set_user_preference(whatsapp::PREF_CONSENT, 1, $learner->id);
        whatsapp::send($learner, 'reminder');
        $body = json_decode((string) $this->requests[0]['request']->getBody(), true);
        $this->assertSame('4915112345678', $body['to']);
        $this->assertSame('ar', $body['template']['language']['code']);
    }

    public function test_a_template_that_is_not_allowed_is_an_error(): void {
        $learner = $this->getDataGenerator()->create_user(['phone1' => '01001234567']);
        set_user_preference(whatsapp::PREF_CONSENT, 1, $learner->id);
        $this->expectExceptionMessageMatches('/big_sale/');
        external\whatsapp::execute((int) $learner->id, 'big_sale');
    }

    /**
     * Numbers as people type them.
     *
     * @return array[]
     */
    public static function phones(): array {
        return [
            'Egyptian' => ['01001234567', '+201001234567'],
            'Arabic digits' => ['٠١٠٠١٢٣٤٥٦٧', '+201001234567'],
            'Egyptian with the code' => ['+20 100 123 4567', '+201001234567'],
            'code and zero' => ['+20 0100 123 4567', '+201001234567'],
            '00' => ['0020 100 123 4567', '+201001234567'],
            'German' => ['+49 151 1234 5678', '+4915112345678'],
            'German with 00' => ['0049 151 1234 5678', '+4915112345678'],
            'country not clear' => ['15112345678', ''],
            'broken' => ['0100123', ''],
            'none' => ['', ''],
        ];
    }

    /**
     * A number is only used when its country is certain.
     *
     * @dataProvider phones
     * @param string $typed
     * @param string $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('phones')]
    public function test_phone_numbers(string $typed, string $expected): void {
        $this->assertSame($expected, whatsapp::phone($typed));
    }
}
