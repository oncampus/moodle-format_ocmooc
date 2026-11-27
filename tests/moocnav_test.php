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

/**
 * Tests for the MOOC navigation of the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(moocnav::class)]
final class moocnav_test extends \advanced_testcase {
    /** @var \stdClass Test course. */
    private \stdClass $course;

    /**
     * Create an OC MOOC course and make it the current course.
     */
    protected function setUp(): void {
        global $PAGE;

        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['format' => 'ocmooc', 'numsections' => 0]);
        $PAGE->set_course($this->course);
    }

    /**
     * Get the CSS classes of the navigation entries.
     *
     * @return string[]
     */
    private function classes(): array {
        return array_column(moocnav::get_moocnav_entries(), 'class');
    }

    /**
     * Students see the standard areas in a fixed order.
     */
    public function test_entries_for_students(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));

        $classes = $this->classes();

        $this->assertSame('coursetab', $classes[0]);
        $this->assertContains('participantstab', $classes);
        $this->assertContains('badgestab', $classes);
        $this->assertContains('forumlisttab', $classes);
        $this->assertNotContains('socialtab', $classes);
        $this->assertLessThan(array_search('forumlisttab', $classes), array_search('badgestab', $classes));
    }

    /**
     * Every course gets a discussion forum when it is created.
     */
    public function test_discussion_forum_entry_exists(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));

        $this->assertContains('discussiontab', $this->classes());
    }

    /**
     * The social area only appears after the first link was created.
     */
    public function test_social_entry_requires_a_link(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        $this->assertNotContains('socialtab', $this->classes());

        $this->getDataGenerator()->get_plugin_generator('format_ocmooc')->create_social_link([
            'course' => $this->course->shortname,
            'title' => 'Course video',
            'url' => 'https://www.example.com/v/1',
            'type' => 'youtube',
        ]);

        $this->assertContains('socialtab', $this->classes());
    }

    /**
     * Guests only see the participants when the site allows it.
     */
    public function test_participants_entry_for_guests_follows_setting(): void {
        $this->setGuestUser();

        set_config('participants_guest', 0, 'format_ocmooc');
        $this->assertNotContains('participantstab', $this->classes());

        set_config('participants_guest', 1, 'format_ocmooc');
        $this->assertContains('participantstab', $this->classes());
    }

    /**
     * The participants entry points to the participants view of the course.
     */
    public function test_participants_entry_links_to_course_view(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));

        $entries = array_column(moocnav::get_moocnav_entries(), null, 'class');

        $url = $entries['participantstab']['url'];
        $this->assertStringEndsWith('/course/format/ocmooc/views/participants.php', $url->get_path());
        $this->assertEquals($this->course->id, $url->get_param('courseid'));
    }

    /**
     * The dropdown offers the unenrol link only to users who may use it.
     */
    public function test_dropdown_items_follow_unenrol_capability(): void {
        global $DB;

        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        $contextid = \context_course::instance($this->course->id)->id;
        $this->setUser($student);

        assign_capability('enrol/manual:unenrolself', CAP_PREVENT, $roleid, $contextid, true);
        $this->assertSame([], moocnav::get_drowdown_items());

        assign_capability('enrol/manual:unenrolself', CAP_ALLOW, $roleid, $contextid, true);
        $items = moocnav::get_drowdown_items();
        $this->assertCount(1, $items);
        $this->assertSame(get_string('unenrolme', 'enrol', $this->course->fullname), $items[0]['name']);
    }
}
