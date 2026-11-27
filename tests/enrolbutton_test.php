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
 * Tests for the enrolment check of the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(enrolbutton::class)]
final class enrolbutton_test extends \advanced_testcase {
    /** @var \stdClass Test course. */
    private \stdClass $course;

    /**
     * Create an OC MOOC course and make it the current course.
     */
    protected function setUp(): void {
        global $PAGE;

        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['format' => 'ocmooc']);
        $PAGE->set_course($this->course);
    }

    /**
     * Enrolled users do not need the enrol button.
     */
    public function test_enrolled_user(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));

        $this->assertTrue(enrolbutton::is_current_user_enrolled());
    }

    /**
     * Users without enrolment need the enrol button.
     */
    public function test_user_without_enrolment(): void {
        $this->setUser($this->getDataGenerator()->create_user());

        $this->assertFalse(enrolbutton::is_current_user_enrolled());
    }

    /**
     * Suspended enrolments do not count.
     */
    public function test_suspended_enrolment(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $this->course->id, 'student', 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $this->setUser($user);

        $this->assertFalse(enrolbutton::is_current_user_enrolled());
    }

    /**
     * Guests are not enrolled.
     */
    public function test_guest(): void {
        $this->setGuestUser();

        $this->assertFalse(enrolbutton::is_current_user_enrolled());
    }
}
