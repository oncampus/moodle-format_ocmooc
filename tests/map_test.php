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
 * Tests for the participant locations of the OC MOOC course format.
 *
 * None of the tests needs the GeoNames API: every city of the course is mapped beforehand.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(map::class)]
final class map_test extends \advanced_testcase {
    /** @var \stdClass Test course. */
    private \stdClass $course;

    /** @var \format_ocmooc_generator Plugin data generator. */
    private \format_ocmooc_generator $generator;

    /**
     * Create a course with two participants in Luebeck, one in Hamburg and one without city.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course(['format' => 'ocmooc', 'numsections' => 0]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('format_ocmooc');

        $this->enrol_user('Luebeck', 'DE');
        $this->enrol_user('Luebeck', 'DE');
        $this->enrol_user('Hamburg', 'DE');
        $this->enrol_user('', '');
    }

    /**
     * Create a user in a city and enrol the user in the course.
     *
     * @param string $city City of the user.
     * @param string $country Country code of the user.
     * @param \stdClass|null $course Course to enrol in, defaults to the test course.
     */
    private function enrol_user(string $city, string $country, ?\stdClass $course = null): void {
        $user = $this->getDataGenerator()->create_user(['city' => $city, 'country' => $country]);
        $this->getDataGenerator()->enrol_user($user->id, ($course ?? $this->course)->id, 'student');
    }

    /**
     * Map markers to participant counts by location name.
     *
     * @param array $markers Markers as returned by the map class.
     * @return int[]
     */
    private function counts(array $markers): array {
        $counts = [];
        foreach ($markers as $marker) {
            $counts[$marker->location_name] = (int) $marker->participant_count;
        }
        ksort($counts);
        return $counts;
    }

    /**
     * Call a private method of the map class.
     *
     * @param string $method Method name.
     * @param array $args Method arguments.
     * @return mixed
     */
    private function call(string $method, array $args): mixed {
        return (new \ReflectionMethod(map::class, $method))->invokeArgs(new map(), $args);
    }

    /**
     * Mapped cities become markers with the number of participants.
     */
    public function test_get_markers_counts_participants_per_location(): void {
        $this->generator->create_location(['city' => 'Luebeck', 'country' => 'DE', 'latitude' => 53.8655, 'longitude' => 10.6866]);
        $this->generator->create_location(['city' => 'Hamburg', 'country' => 'DE', 'latitude' => 53.5511, 'longitude' => 9.9937]);

        $markers = $this->call('get_markers', [$this->course->id]);

        $this->assertSame(['Hamburg' => 1, 'Luebeck' => 2], $this->counts($markers));
    }

    /**
     * Participants of other courses are not counted.
     */
    public function test_get_markers_ignores_other_courses(): void {
        $this->generator->create_location(['city' => 'Luebeck', 'country' => 'DE', 'latitude' => 53.8655, 'longitude' => 10.6866]);
        $other = $this->getDataGenerator()->create_course(['format' => 'ocmooc', 'numsections' => 0]);
        $this->enrol_user('Luebeck', 'DE', $other);

        $markers = $this->call('get_markers', [$this->course->id]);

        $this->assertSame(['Luebeck' => 2], $this->counts($markers));
    }

    /**
     * The public method returns the markers when all cities are already mapped.
     */
    public function test_fetch_course_participant_locations_returns_markers(): void {
        $this->generator->create_location(['city' => 'Luebeck', 'country' => 'DE', 'latitude' => 53.8655, 'longitude' => 10.6866]);
        $this->generator->create_location(['city' => 'Hamburg', 'country' => 'DE', 'latitude' => 53.5511, 'longitude' => 9.9937]);

        $markers = (new map())->fetch_course_participant_locations($this->course->id);

        $this->assertSame(['Hamburg' => 1, 'Luebeck' => 2], $this->counts($markers));
    }

    /**
     * Only cities without a mapping and not marked as invalid are looked up.
     */
    public function test_get_missing_cities(): void {
        global $DB;

        $this->generator->create_location(['city' => 'Luebeck', 'country' => 'DE', 'latitude' => 53.8655, 'longitude' => 10.6866]);
        $this->enrol_user('Kiel', 'DE');
        $this->enrol_user('Nowhere', 'DE');
        $DB->insert_record('format_ocmooc_invalidlocs', ['city' => 'Nowhere', 'country' => 'DE']);

        $missing = $this->call('get_missing_cities', [$this->course->id]);

        $this->assertSame(['Hamburg', 'Kiel'], $this->sorted_cities($missing));
    }

    /**
     * Get the sorted city names of missing city records.
     *
     * @param array $missing Records as returned by get_missing_cities.
     * @return string[]
     */
    private function sorted_cities(array $missing): array {
        $cities = array_values(array_map(fn($record) => $record->city, $missing));
        sort($cities);
        return $cities;
    }

    /**
     * Invalid cities are stored once per country, a global entry is stored on top.
     */
    public function test_add_invalid_location_is_idempotent(): void {
        global $DB;

        $this->call('add_invalid_location', ['Nowhere', 'DE']);
        $this->call('add_invalid_location', ['Nowhere', 'DE']);
        $this->assertSame(1, $DB->count_records('format_ocmooc_invalidlocs', ['city' => 'Nowhere']));

        $this->call('add_invalid_location', ['Nowhere', null]);
        $this->call('add_invalid_location', ['Nowhere', null]);
        $this->assertSame(2, $DB->count_records('format_ocmooc_invalidlocs', ['city' => 'Nowhere']));
    }
}
