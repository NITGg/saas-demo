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

use local_nit_assistant\admin\setting_secret;
use local_nit_assistant\chat\access;
use local_nit_assistant\chat\bodies;
use local_nit_assistant\chat\conversation;
use local_nit_assistant\chat\service;
use local_nit_assistant\inbox\manager;
use local_nit_assistant\llm\client;
use local_nit_assistant\local\launcher;
use local_nit_assistant\tests\fake_client;
use local_nit_assistant\tools\context;
use local_nit_assistant\tools\registry;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/fake_client.php');

/**
 * The Arabic tutor inside courses: who gets it, what its tools return, and
 * that the text of the chat is not stored unless the academy asks for it.
 *
 * @package    local_nit_assistant
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\local_nit_assistant\chat\access::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_nit_assistant\chat\bodies::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_nit_assistant\chat\conversation::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_nit_assistant\local\launcher::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_nit_assistant\tutor\learner::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_nit_assistant\tutor\vocabulary::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_nit_assistant\tools\tutor\learner_profile::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_nit_assistant\tools\tutor\lesson_vocab::class)]
final class tutor_test extends \advanced_testcase {
    /** @var \stdClass The learner's course. */
    private \stdClass $course;

    /** @var \stdClass A course the learner is not in. */
    private \stdClass $other;

    /** @var \stdClass */
    private \stdClass $learner;

    /** @var fake_client */
    private fake_client $llm;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $CFG->nit_crypto_key = 'base64:' . base64_encode(random_bytes(32));
        set_config('enabled', 1, 'local_nit_assistant');
        set_config('dailybudget', '5', 'local_nit_assistant');
        (new setting_secret('local_nit_assistant/apikey', 'k', '', ''))->write_setting('sk-ant-test');
        $this->llm = new fake_client();
        \core\di::set(client::class, $this->llm);

        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['fullname' => 'Arabic A1', 'enablecompletion' => 1]);
        $this->other = $gen->create_course(['fullname' => 'Arabic B2']);
        $this->learner = $gen->create_and_enrol($this->course);
        $this->word($this->course, 1, 'شكرًا', 'شُكْرًا', 'shukran', 'Thank you', 'شكرًا يا سارة.');
        $this->word($this->course, 2, 'مدرّس / مهندسة', 'مُدَرِّس / مُهَنْدِسَة', 'mudarris / muhandisa', 'teacher / engineer (f)',
            'ماريا مهندسة.');
        $this->word($this->course, 2, 'أعمل في', 'أَعْمَلُ في', 'aʿmal fī', 'I work in', 'أعمل في مكتبة.');
        $this->word($this->other, 1, 'اقتصاد', 'اِقْتِصاد', 'iqtiṣād', 'economy', 'اقتصاد البلد.');
    }

    /**
     * Add a word to a course's glossary, as pm/ih-cairo/setup/course-glossary.php writes it.
     *
     * @param \stdClass $course
     * @param int $lesson
     * @param string $ar
     * @param string $vowelled
     * @param string $translit
     * @param string $en
     * @param string $example
     * @return void
     */
    private function word(
        \stdClass $course,
        int $lesson,
        string $ar,
        string $vowelled,
        string $translit,
        string $en,
        string $example
    ): void {
        global $DB;
        $glossary = $DB->get_record('glossary', ['course' => $course->id])
            ?: $this->getDataGenerator()->create_module('glossary', ['course' => $course->id]);
        $category = ['glossaryid' => $glossary->id, 'name' => "Lesson {$lesson}"];
        $categoryid = $DB->get_field('glossary_categories', 'id', $category)
            ?: $DB->insert_record('glossary_categories', (object) $category);
        $entry = $this->getDataGenerator()->get_plugin_generator('mod_glossary')->create_content($glossary, [
            'concept' => $ar, 'approved' => 1,
            'definition' => "<p><span class=\"nit-v-ar\" lang=\"ar\">{$vowelled}</span><br><span class=\"nit-v-tr\">{$translit}"
                . "</span><br><span class=\"nit-v-en\">{$en}</span><span class=\"nit-v-ex\">{$example}</span></p>",
        ]);
        $DB->insert_record('glossary_entries_categories', (object) ['categoryid' => $categoryid, 'entryid' => $entry->id]);
    }

    /**
     * Run a tool as the model would.
     *
     * @param string $name
     * @param array $input
     * @param int|null $courseid
     * @param int|null $userid
     * @param string $mode
     * @return array
     */
    private function tool(
        string $name,
        array $input = [],
        ?int $courseid = null,
        ?int $userid = null,
        string $mode = 'tutor'
    ): array {
        $ctx = new context(1, 'turn-1', $mode, 'web', 'en', $userid ?? (int) $this->learner->id, time(),
            $courseid ?? (int) $this->course->id);
        return (new registry())->execute($ctx, $name, $input, 'toolu_1');
    }

    /**
     * Send a message in the tutor chat.
     *
     * @param string $text
     * @return \stdClass the conversation
     */
    private function say(string $text): \stdClass {
        $conv = conversation::find_or_create((int) $this->learner->id, null, ['lang' => 'en', 'mode' => 'tutor']);
        (new service())->send($conv, $text, static fn() => null, null, null, (int) $this->course->id);
        return $conv;
    }

    public function test_only_someone_in_the_course_gets_the_tutor_there(): void {
        global $CFG;
        $courseid = (int) $this->course->id;
        $this->assertSame($courseid, access::tutor_course((int) $this->learner->id, $courseid));
        $this->assertSame($courseid, access::tutor_course((int) get_admin()->id, $courseid));

        $outsider = $this->getDataGenerator()->create_user();
        $this->assertSame(0, access::tutor_course((int) $outsider->id, $courseid), 'not enrolled');
        $suspended = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($suspended->id, $courseid, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->assertSame(0, access::tutor_course((int) $suspended->id, $courseid), 'suspended enrolment');
        $this->assertSame(0, access::tutor_course(0, $courseid), 'visitor');
        $this->assertSame(0, access::tutor_course((int) $CFG->siteguest, $courseid), 'guest');
        $this->assertSame(0, access::tutor_course((int) $this->learner->id, SITEID), 'the site is not a course');
        $this->assertSame(0, access::tutor_course((int) $this->learner->id, 999999), 'no such course');
    }

    public function test_the_tools_refuse_a_user_who_is_not_in_the_course(): void {
        $outsider = (int) $this->getDataGenerator()->create_user()->id;
        foreach (['learner_profile' => [], 'lesson_vocab' => ['query' => 'thank']] as $name => $input) {
            $this->assertTrue($this->tool($name, $input)['ok']);
            $this->assertSame('not_authorized', $this->tool($name, $input, null, $outsider)['code'], $name);
            $this->assertSame('not_authorized', $this->tool($name, $input, (int) $this->other->id)['code'], $name);
        }
    }

    public function test_tutor_tools_are_only_offered_to_the_tutor(): void {
        $names = array_column((new registry())->definitions('tutor'), 'name');
        sort($names);
        $this->assertSame(['handoff_to_human', 'learner_profile', 'lesson_vocab', 'search_help'], $names);
        foreach (['sales', 'student', 'teacher'] as $mode) {
            $this->assertNotContains('lesson_vocab', array_column((new registry())->definitions($mode), 'name'));
            $this->assertSame('not_authorized', $this->tool('lesson_vocab', ['query' => 'x'], null, null, $mode)['code']);
        }
        $this->assertSame('not_authorized', $this->tool('my_payments')['code']);
    }

    /**
     * Ways a learner writes a word, and the entry they mean.
     *
     * @return array
     */
    public static function word_provider(): array {
        return [
            'without vowel marks or shadda' => ['مهندسه', 'مدرّس / مهندسة'],
            'with the article' => ['المهندسة', 'مدرّس / مهندسة'],
            'vowelled' => ['مُهَنْدِسَة', 'مدرّس / مهندسة'],
            'English, any case' => ['Engineer', 'مدرّس / مهندسة'],
            'transliteration without accents' => ['amal', 'أعمل في'],
            'joined to "and"' => ['ومهندسة', 'مدرّس / مهندسة'],
            'only in the example' => ['مكتبة', 'أعمل في'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('word_provider')]
    public function test_a_word_is_found_however_it_is_written(string $query, string $expected): void {
        $entries = $this->tool('lesson_vocab', ['query' => $query])['data']['entries'];
        $this->assertSame([$expected], array_column($entries, 'ar'));
    }

    public function test_an_entry_has_its_parts_and_words_of_other_courses_are_not_found(): void {
        $this->assertSame([['lesson' => 1, 'ar' => 'شكرًا', 'vowelled' => 'شُكْرًا', 'translit' => 'shukran', 'en' => 'Thank you',
            'example' => 'شكرًا يا سارة.', 'example_en' => '', 'note' => '', 'already_taught' => true]], $this->tool('lesson_vocab', ['query' => 'thank you'])['data']['entries']);
        $found = fn(array $input): array => array_column($this->tool('lesson_vocab', $input)['data']['entries'], 'lesson');
        $this->assertSame([2], $found(['query' => 'thank you engineer', 'lesson' => 2]), 'only the lesson asked for');
        $this->assertSame([2], $found(['query' => 'engineer', 'lesson' => 1]), 'the model guessed the wrong lesson');

        $this->assertFalse($this->tool('lesson_vocab', ['query' => 'engineer'])['data']['entries'][0]['already_taught'], 'lesson 2');

        $missing = $this->tool('lesson_vocab', ['query' => 'economy'])['data'];
        $this->assertSame([], $missing['entries'], 'economy is taught in the other course');
        $this->assertSame(['شُكْرًا = Thank you'], $missing['words_taught'], 'only lesson 1 is reached');
    }

    public function test_a_hidden_glossary_is_not_read(): void {
        global $DB;
        set_coursemodule_visible(get_coursemodule_from_instance(
            'glossary',
            $DB->get_field('glossary', 'id', ['course' => $this->course->id])
        )->id, 0);
        $this->assertSame([], $this->tool('lesson_vocab', ['query' => 'engineer'])['data']['entries']);
    }

    public function test_the_lesson_reached_is_the_learners_own_highest_completed_section(): void {
        $gen = $this->getDataGenerator();
        $page = $gen->create_module('page', ['course' => $this->course->id, 'section' => 2,
            'completion' => COMPLETION_TRACKING_MANUAL]);
        $gen->create_module('page', ['course' => $this->course->id, 'section' => 3, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $classmate = $gen->create_and_enrol($this->course);
        $cm = get_coursemodule_from_id('page', $page->cmid);
        (new \completion_info($this->course))->update_state($cm, COMPLETION_COMPLETE, $this->learner->id);

        $profile = $this->tool('learner_profile')['data'];
        $this->assertSame(['A1', 'Arabic A1', 2, 'en'], [$profile['level'], $profile['course'], $profile['lesson'],
            $profile['lang']]);
        $this->assertSame(1, $this->tool('learner_profile', [], null, (int) $classmate->id)['data']['lesson']);
    }

    public function test_the_model_is_told_where_the_learner_is_but_not_who_they_are(): void {
        $this->llm->script = [fake_client::text('أهلًا')];
        $this->say('Hello');
        $request = $this->llm->requests[0];
        $this->assertStringContainsString('Arabic learning assistant', $request['system']);
        $this->assertStringContainsString('This is a learning aid, not a final assessment.', $request['system']);
        $this->assertStringNotContainsString('{', $request['system'], 'every placeholder is filled');
        $this->assertStringContainsString('Course: Arabic A1', $request['volatile']);
        $this->assertStringContainsString('Lesson reached: 1', $request['volatile']);
        $this->assertStringNotContainsString('reply in that language', $request['volatile'], 'they quote Arabic in English');
        foreach (['firstname', 'lastname', 'email'] as $field) {
            $this->assertStringNotContainsString($this->learner->$field, json_encode($request));
        }
    }

    public function test_the_text_is_not_stored_but_the_chat_still_follows(): void {
        global $DB;
        $this->llm->script = [
            fake_client::tools([['lesson_vocab', ['query' => 'secretword']]]),
            fake_client::text('First answer'),
            fake_client::text('Second answer'),
        ];
        $conv = $this->say('My secretword question');
        $this->say('And another');

        $this->assertSame(['My secretword question', 'First answer', 'And another'], array_column(
            $this->llm->requests[2]['messages'],
            'text'
        ), 'the model sees the chat so far');
        $this->assertSame(['My secretword question', 'First answer', 'And another', 'Second answer'], array_column(
            conversation::messages((int) $conv->id),
            'text'
        ), 'so does the learner');

        $stored = json_encode([$DB->get_records('local_nit_asst_msg'), $DB->get_records('local_nit_asst_audit')]);
        $this->assertStringNotContainsString('secretword', $stored);
        $this->assertStringNotContainsString('answer', $stored);
        $this->assertSame(3, $DB->count_records('local_nit_asst_event', ['kind' => 'tutor']), 'the cost is');
        $this->assertSame(['tutor'], array_column(manager::usage()['kinds'], 'kind'));

        $DB->set_field('local_nit_asst_conv', 'lastmessageat', time() - bodies::TTL - 1, ['id' => $conv->id]);
        bodies::cleanup(time());
        $this->assertSame([], conversation::messages((int) $conv->id), 'dropped once the chat is idle');
    }

    public function test_the_text_is_stored_when_the_academy_turns_it_on_or_the_team_must_read_it(): void {
        global $DB;
        $this->llm->script = [fake_client::text('One')];
        set_config('tutor_logbodies', 1, 'local_nit_assistant');
        $conv = $this->say('Kept');
        $this->assertSame(['Kept', 'One'], $DB->get_fieldset_select('local_nit_asst_msg', 'content', 'convid = ? ORDER BY id',
            [$conv->id]));

        set_config('tutor_logbodies', 0, 'local_nit_assistant');
        manager::take_over((int) $conv->id, (int) get_admin()->id);
        $this->say('For the team');
        $this->assertTrue($DB->record_exists_select('local_nit_asst_msg', "content = 'For the team'"));
    }

    public function test_the_tutor_chat_is_separate_from_the_support_chat(): void {
        $userid = (int) $this->learner->id;
        $support = conversation::find_or_create($userid, null, ['mode' => 'student']);
        $tutor = conversation::find_or_create($userid, null, ['mode' => 'tutor']);
        $this->assertNotEquals($support->id, $tutor->id);
        $this->assertEquals($tutor->id, conversation::find($userid, null, 'web', null, true)->id);
        $this->assertEquals($support->id, conversation::find($userid, null)->id);
        conversation::close($userid, null, 'web', true);
        $this->assertNull(conversation::find($userid, null, 'web', null, true));
        $this->assertNotNull(conversation::find($userid, null));
    }

    public function test_switching_the_tutor_off_hides_the_chat_in_courses_only(): void {
        $this->setUser($this->learner);
        $courseid = (int) $this->course->id;
        $this->assertTrue(launcher::should_show('incourse', $courseid));
        $this->assertSame($courseid, launcher::data($courseid)['course']);
        $this->assertSame('Arabic tutor', launcher::data($courseid)['strings']['chat_title']);
        $this->assertSame(0, launcher::data()['course']);
        $this->assertSame('Ask us', launcher::data()['strings']['chat_title']);
        $this->assertSame(0, launcher::data((int) $this->other->id)['course'], 'a course page they may only look at');

        set_config('tutor_enabled', 0, 'local_nit_assistant');
        $this->assertFalse(launcher::should_show('incourse', $courseid));
        $this->assertTrue(launcher::should_show('standard'));
        $this->assertSame(0, access::tutor_course((int) $this->learner->id, $courseid));
    }
}
