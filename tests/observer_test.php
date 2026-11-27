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
 * Tests for the course event observers of the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\format_ocmooc_observer::class)]
final class observer_test extends \advanced_testcase {
    /**
     * Count the social forums of a course.
     *
     * @param int $courseid Course id.
     * @return int
     */
    private function social_forums(int $courseid): int {
        global $DB;

        return $DB->count_records('forum', ['course' => $courseid, 'type' => 'social']);
    }

    /**
     * New OC MOOC courses get a social forum.
     */
    public function test_course_created_adds_social_forum(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['format' => 'ocmooc']);

        $this->assertSame(1, $this->social_forums($course->id));
    }

    /**
     * Courses in other formats get no social forum.
     */
    public function test_course_created_ignores_other_formats(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['format' => 'topics']);

        $this->assertSame(0, $this->social_forums($course->id));
    }

    /**
     * Switching a course to the OC MOOC format adds the social forum once.
     */
    public function test_course_updated_adds_social_forum_once(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['format' => 'topics']);
        $DB->set_field('course', 'format', 'ocmooc', ['id' => $course->id]);

        for ($i = 0; $i < 2; $i++) {
            \core\event\course_updated::create([
                'objectid' => $course->id,
                'context' => \context_course::instance($course->id),
                'other' => ['shortname' => $course->shortname, 'fullname' => $course->fullname, 'updatedfields' => []],
            ])->trigger();
        }

        $this->assertSame(1, $this->social_forums($course->id));
    }
}
