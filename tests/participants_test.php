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

namespace format_ocmooc;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the participants list of the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(participants::class)]
final class participants_test extends \advanced_testcase {
    /** @var \stdClass Test course. */
    private \stdClass $course;

    /**
     * Create an OC MOOC course.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['format' => 'ocmooc', 'numsections' => 0]);
    }

    /**
     * Create the participants object for the course.
     *
     * @return participants
     */
    private function participants(): participants {
        $url = new \moodle_url('/course/format/ocmooc/views/participants.php', ['courseid' => $this->course->id]);
        return new participants($this->course->id, $url);
    }

    /**
     * Call a protected or private method.
     *
     * @param object $object Object to call the method on.
     * @param string $method Method name.
     * @param array $args Method arguments.
     * @return mixed
     */
    private function call(object $object, string $method, array $args = []): mixed {
        return (new \ReflectionMethod($object, $method))->invokeArgs($object, $args);
    }

    /**
     * Store the participant settings of the course.
     *
     * @param array $settings Columns of format_ocmooc_parts.
     */
    private function store_settings(array $settings): void {
        $this->getDataGenerator()->get_plugin_generator('format_ocmooc')
            ->create_participant_settings(['course' => $this->course->shortname] + $settings);
    }

    /**
     * Allow students to unenrol themselves from manual enrolments.
     *
     * @param int $permission CAP_ALLOW or CAP_PREVENT.
     */
    private function set_unenrol_permission(int $permission): void {
        global $DB;

        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability(
            'enrol/manual:unenrolself',
            $permission,
            $roleid,
            \context_course::instance($this->course->id)->id,
            true
        );
    }

    /**
     * Students with the capability get a link to unenrol themselves.
     */
    public function test_get_unenrol_url_for_enrolled_student(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->set_unenrol_permission(CAP_ALLOW);
        $this->setUser($student);

        $result = $this->participants()->get_unenrol_url();

        $this->assertIsArray($result);
        [$url, $label] = $result;
        $this->assertStringEndsWith('/enrol/manual/unenrolself.php', $url->get_path());
        $this->assertNotEmpty($url->get_param('enrolid'));
        $this->assertSame(get_string('unenrolme', 'enrol', $this->course->fullname), $label);
    }

    /**
     * Without the capability there is no unenrol link.
     */
    public function test_get_unenrol_url_requires_capability(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->set_unenrol_permission(CAP_PREVENT);
        $this->setUser($student);

        $this->assertFalse($this->participants()->get_unenrol_url());
    }

    /**
     * Users who are not enrolled have nothing to unenrol from.
     */
    public function test_get_unenrol_url_requires_enrolment(): void {
        $this->set_unenrol_permission(CAP_ALLOW);
        $this->setUser($this->getDataGenerator()->create_user());

        $this->assertFalse($this->participants()->get_unenrol_url());
    }

    /**
     * Guests are sent back to the course when the guest list is disabled.
     */
    public function test_check_guest_access_redirects_guests(): void {
        set_config('participants_guest', 0, 'format_ocmooc');
        $this->setGuestUser();

        $this->expectException(\moodle_exception::class);
        $this->participants()->check_guest_access();
    }

    /**
     * Guests may stay when the guest list is enabled.
     */
    public function test_check_guest_access_allows_guests_when_enabled(): void {
        set_config('participants_guest', 1, 'format_ocmooc');
        $this->setGuestUser();

        $this->expectNotToPerformAssertions();
        $this->participants()->check_guest_access();
    }

    /**
     * Students are never redirected.
     */
    public function test_check_guest_access_allows_students(): void {
        set_config('participants_guest', 0, 'format_ocmooc');
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));

        $this->expectNotToPerformAssertions();
        $this->participants()->check_guest_access();
    }

    /**
     * Without course settings the site defaults are used and stored for the course.
     */
    public function test_get_data_falls_back_to_site_settings(): void {
        global $DB;

        $this->setAdminUser();
        set_config('namedisplay', 3, 'format_ocmooc');
        set_config('email', 0, 'format_ocmooc');
        set_config('town', 1, 'format_ocmooc');

        $data = $this->call($this->participants(), 'get_data');

        $this->assertEquals(3, $data->namedisplay);
        $this->assertEquals(0, $data->email);
        $this->assertEquals(1, $data->town);
        $this->assertTrue($DB->record_exists('format_ocmooc_parts', ['courseid' => $this->course->id]));
    }

    /**
     * Course settings win over the site settings.
     */
    public function test_get_data_prefers_course_settings(): void {
        $this->setAdminUser();
        set_config('namedisplay', 3, 'format_ocmooc');
        $this->store_settings(['namedisplay' => 1]);

        $data = $this->call($this->participants(), 'get_data');

        $this->assertEquals(1, $data->namedisplay);
    }

    /**
     * Guests use the guest settings and nothing is stored.
     */
    public function test_get_data_uses_guest_settings_for_guests(): void {
        global $DB;

        set_config('namedisplay_guest', 2, 'format_ocmooc');
        set_config('email_guest', 0, 'format_ocmooc');
        $this->setGuestUser();

        $data = $this->call($this->participants(), 'get_data');

        $this->assertEquals(2, $data->namedisplay);
        $this->assertEquals(0, $data->email);
        $this->assertFalse($DB->record_exists('format_ocmooc_parts', ['courseid' => $this->course->id]));
    }

    /**
     * Saving the form creates the settings record first and updates it afterwards.
     */
    public function test_handle_data_inserts_and_updates(): void {
        global $DB;

        $participants = $this->participants();

        $id = $this->call($participants, 'handle_data', [(object) ['namedisplay' => 2, 'email' => 1]]);
        $this->assertGreaterThan(0, $id);
        $record = $DB->get_record('format_ocmooc_parts', ['courseid' => $this->course->id], '*', MUST_EXIST);
        $this->assertEquals(2, $record->namedisplay);
        $this->assertEquals(1, $record->email);
        $this->assertEquals(0, $record->profilepicture);

        $result = $this->call($participants, 'handle_data', [(object) ['namedisplay' => 1, 'showgroups' => 1]]);
        $this->assertTrue($result);
        $this->assertSame(1, $DB->count_records('format_ocmooc_parts', ['courseid' => $this->course->id]));
        $record = $DB->get_record('format_ocmooc_parts', ['courseid' => $this->course->id], '*', MUST_EXIST);
        $this->assertEquals($id, $record->id);
        $this->assertEquals(1, $record->namedisplay);
        $this->assertEquals(0, $record->email);
        $this->assertEquals(1, $record->showgroups);
    }

    /**
     * Provider for the name column: setting, column, sortable.
     *
     * @return array
     */
    public static function name_column_provider(): array {
        return [
            'full name' => [0, 'fullname', true],
            'user name' => [1, 'username', true],
            'anonymised' => [2, 'name', false],
            'shortened surname' => [3, 'name', false],
        ];
    }

    /**
     * The name display setting decides the name column and whether it is sortable.
     *
     * @param int $namedisplay Setting value.
     * @param string $column Expected column name.
     * @param bool $sortable Whether the column can be sorted.
     */
    #[DataProvider('name_column_provider')]
    public function test_table_header_name_column(int $namedisplay, string $column, bool $sortable): void {
        $this->setAdminUser();
        $this->store_settings(['namedisplay' => $namedisplay, 'profilepicture' => 0, 'email' => 0, 'town' => 0,
            'country' => 0, 'badges' => 0]);

        [$header, $titles, $notsortable] = $this->call($this->participants(), 'prepare_table_header');

        $this->assertSame([$column], $header);
        $this->assertCount(1, $titles);
        $this->assertSame($sortable ? [] : [$column], $notsortable);
    }

    /**
     * Every enabled option adds a column in a fixed order.
     */
    public function test_table_header_lists_enabled_columns(): void {
        $this->setAdminUser();
        $this->store_settings([
            'profilepicture' => 1, 'namedisplay' => 0, 'email' => 1, 'town' => 1, 'country' => 1,
            'roles' => 1, 'showgroups' => 1, 'badges' => 1, 'lastaccess' => 1,
        ]);

        [$header, $titles, $notsortable] = $this->call($this->participants(), 'prepare_table_header');

        $this->assertSame(
            ['profilepicture', 'fullname', 'email', 'city', 'country', 'roles', 'groups', 'badges', 'lastaccess'],
            $header
        );
        $this->assertCount(count($header), $titles);
        $this->assertSame(['profilepicture', 'roles', 'groups', 'badges'], $notsortable);
    }

    /**
     * Render the participants list as the given user.
     *
     * @return string
     */
    private function render_list(): string {
        global $PAGE;

        if ($PAGE->course->id != $this->course->id) {
            $PAGE->set_course($this->course);
        }
        $PAGE->set_url(new \moodle_url('/course/format/ocmooc/views/participants.php', ['courseid' => $this->course->id]));

        ob_start();
        try {
            $this->call($this->participants(), 'render_view_custom');
        } finally {
            $output = ob_get_clean();
        }
        return $output;
    }

    /**
     * The list shows the names of all enrolled participants.
     */
    public function test_render_lists_participants_by_name(): void {
        $generator = $this->getDataGenerator();
        $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Sara', 'lastname' => 'Sample']);
        $viewer = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Sam', 'lastname' => 'Viewer']);
        set_config('displaylist', 1, 'format_ocmooc');
        set_config('displayworldmap', 0, 'format_ocmooc');
        $this->store_settings(['namedisplay' => 0, 'email' => 0, 'profilepicture' => 0]);
        $this->setUser($viewer);

        $output = $this->render_list();

        $this->assertStringContainsString('Sara Sample', $output);
        $this->assertStringContainsString('Sam Viewer', $output);
        $this->assertStringContainsString('id="participants"', $output);
    }

    /**
     * Anonymised lists number the participants instead of naming them.
     */
    public function test_render_anonymises_participants(): void {
        $generator = $this->getDataGenerator();
        $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Sara', 'lastname' => 'Sample']);
        $viewer = $generator->create_and_enrol($this->course, 'student', ['firstname' => 'Sam', 'lastname' => 'Viewer']);
        set_config('displaylist', 1, 'format_ocmooc');
        set_config('displayworldmap', 0, 'format_ocmooc');
        $this->store_settings(['namedisplay' => 2, 'email' => 0, 'profilepicture' => 0]);
        $this->setUser($viewer);

        $output = $this->render_list();

        $this->assertStringContainsString('User 1', $output);
        $this->assertStringNotContainsString('Sara', $output);
        $this->assertStringNotContainsString('Sample', $output);
    }

    /**
     * Email addresses only appear when the setting allows it.
     */
    public function test_render_hides_email_addresses(): void {
        $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['email' => 'sara.sample@example.com']);
        $viewer = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        set_config('displaylist', 1, 'format_ocmooc');
        set_config('displayworldmap', 0, 'format_ocmooc');
        $this->setUser($viewer);

        $this->store_settings(['namedisplay' => 0, 'email' => 0, 'profilepicture' => 0]);
        $this->assertStringNotContainsString('sara.sample@example.com', $this->render_list());

        $this->store_settings(['namedisplay' => 0, 'email' => 1, 'profilepicture' => 0]);
        $this->assertStringContainsString('sara.sample@example.com', $this->render_list());
    }

    /**
     * With the map enabled and the list disabled only the map and the enrolment count appear.
     */
    public function test_render_map_without_list(): void {
        $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $viewer = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        set_config('displaylist', 0, 'format_ocmooc');
        set_config('displayworldmap', 1, 'format_ocmooc');
        $this->setUser($viewer);

        $output = $this->render_list();

        $this->assertStringContainsString('id="map"', $output);
        $this->assertStringContainsString(get_string('enroleduserscount', 'format_ocmooc', 2), $output);
        $this->assertStringNotContainsString('id="participants"', $output);
    }
}
