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

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests for the web services of the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\format_ocmooc_external::class)]
#[RunTestsInSeparateProcesses]
final class external_test extends \advanced_testcase {
    /** @var \stdClass Test course. */
    private \stdClass $course;

    /**
     * Create a course with two participants in a mapped city.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        // The legacy external API file may only be loaded in an isolated process.
        require_once($CFG->dirroot . '/course/format/ocmooc/externallib.php');
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['format' => 'ocmooc', 'numsections' => 0]);
        for ($i = 0; $i < 2; $i++) {
            $user = $this->getDataGenerator()->create_user(['city' => 'Luebeck', 'country' => 'DE']);
            $this->getDataGenerator()->enrol_user($user->id, $this->course->id, 'student');
        }
        $this->getDataGenerator()->get_plugin_generator('format_ocmooc')->create_location([
            'city' => 'Luebeck', 'country' => 'DE', 'latitude' => 53.8655, 'longitude' => 10.6866,
        ]);
    }

    /**
     * The service takes the course id only.
     */
    public function test_get_participant_locations_parameters(): void {
        $parameters = \format_ocmooc_external::get_participant_locations_parameters();

        $this->assertSame(['courseid'], array_keys($parameters->keys));
    }

    /**
     * Participants can load the locations of their course.
     */
    public function test_get_participant_locations_returns_locations(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));

        $result = \format_ocmooc_external::get_participant_locations($this->course->id);
        $result = external_api::clean_returnvalue(\format_ocmooc_external::get_participant_locations_returns(), $result);

        $this->assertCount(1, $result['locations']);
        $this->assertSame('Luebeck', $result['locations'][0]['location_name']);
        $this->assertSame(2, $result['locations'][0]['participant_count']);
        $this->assertEqualsWithDelta(53.8655, $result['locations'][0]['latitude'], 0.0001);
        $this->assertEqualsWithDelta(10.6866, $result['locations'][0]['longitude'], 0.0001);
    }

    /**
     * Users who cannot access the course get no locations.
     */
    public function test_get_participant_locations_requires_course_access(): void {
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\moodle_exception::class);
        \format_ocmooc_external::get_participant_locations($this->course->id);
    }
}
