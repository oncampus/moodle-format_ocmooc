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

/**
 * Data generator for the OC MOOC course format.
 *
 * Courses are referenced by idnumber (or shortname as fallback), sections by number.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class format_ocmooc_generator extends component_generator_base {
    /**
     * Turn an existing section into a lection of a chapter.
     *
     * The chapter section must precede its lections and no other chapter may lie in between.
     *
     * @param array $record Keys: course, section, chapter.
     * @return void
     */
    public function create_lection(array $record): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $courseid = $this->get_courseid($record['course']);
        $modinfo = get_fast_modinfo($courseid);
        $section = $modinfo->get_section_info((int) $record['section'], MUST_EXIST);
        $chapter = $modinfo->get_section_info((int) $record['chapter'], MUST_EXIST);
        if ($chapter->section >= $section->section) {
            throw new coding_exception('A chapter must precede its lections.');
        }

        course_get_format($courseid)->update_section_format_options([
            'id' => $section->id,
            'parent' => $chapter->section,
        ]);
        rebuild_course_cache($courseid, true);
    }

    /**
     * Create chapters and lections for a course that has no sections besides section 0.
     *
     * Example: [2, 0] creates chapter 1 with two lections and chapter 2 without lections.
     *
     * @param stdClass|int $course Course or course id.
     * @param int[] $lectioncounts Number of lections per chapter.
     * @return array One entry per chapter: ['id' => section id, 'lections' => [section ids]].
     */
    public function create_structure($course, array $lectioncounts): array {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');

        $courseid = is_object($course) ? (int) $course->id : (int) $course;
        $total = count($lectioncounts) + array_sum($lectioncounts);
        course_create_sections_if_missing($courseid, range(0, $total));

        $modinfo = get_fast_modinfo($courseid);
        $format = course_get_format($courseid);
        $number = 1;
        $structure = [];
        foreach ($lectioncounts as $count) {
            $chapter = $modinfo->get_section_info($number);
            $entry = ['id' => (int) $chapter->id, 'lections' => []];
            $number++;
            for ($i = 0; $i < $count; $i++) {
                $lection = $modinfo->get_section_info($number);
                $format->update_section_format_options(['id' => $lection->id, 'parent' => $chapter->section]);
                $entry['lections'][] = (int) $lection->id;
                $number++;
            }
            $structure[] = $entry;
        }
        rebuild_course_cache($courseid, true);
        return $structure;
    }

    /**
     * Create a social media link.
     *
     * @param array $record Keys: course, title, url, type, optional sortorder.
     * @return stdClass
     */
    public function create_social_link(array $record): stdClass {
        global $DB;

        $link = (object) [
            'courseid' => $this->get_courseid($record['course']),
            'title' => $record['title'],
            'url' => $record['url'],
            'type' => $record['type'],
            'sortorder' => (int) ($record['sortorder'] ?? 0),
            'created' => time(),
            'updated' => time(),
        ];
        $link->id = $DB->insert_record('format_ocmooc_social', $link);
        return $link;
    }

    /**
     * Create or replace the participant list settings of a course.
     *
     * @param array $record Keys: course and any column of format_ocmooc_parts.
     * @return stdClass
     */
    public function create_participant_settings(array $record): stdClass {
        global $DB;

        $courseid = $this->get_courseid($record['course']);
        unset($record['course']);

        $settings = (object) array_merge([
            'courseid' => $courseid,
            'profilepicture' => 1,
            'namedisplay' => 0,
            'email' => 1,
            'town' => 1,
            'country' => 1,
            'badges' => 1,
            'roles' => 0,
            'showgroups' => 0,
            'lastaccess' => 0,
            'created' => time(),
            'edited' => time(),
        ], $record);

        $DB->delete_records('format_ocmooc_parts', ['courseid' => $courseid]);
        $settings->id = $DB->insert_record('format_ocmooc_parts', $settings);
        return $settings;
    }

    /**
     * Create a geocoded location and map a city to it, so no external API is called.
     *
     * @param array $record Keys: city, latitude, longitude, optional country, name_de, name_en.
     * @return stdClass
     */
    public function create_location(array $record): stdClass {
        global $DB;

        $country = !empty($record['country']) ? $record['country'] : null;
        $location = (object) [
            'location_name_de' => $record['name_de'] ?? $record['city'],
            'location_name_en' => $record['name_en'] ?? $record['city'],
            'country' => $country,
            'latitude' => (float) $record['latitude'],
            'longitude' => (float) $record['longitude'],
            'last_checked' => time(),
        ];
        $location->id = $DB->insert_record('format_ocmooc_locations', $location);

        $DB->insert_record('format_ocmooc_mappings', [
            'location_id' => $location->id,
            'city' => $record['city'],
            'country' => $country,
        ]);
        return $location;
    }

    /**
     * Resolve a course id from its idnumber or shortname.
     *
     * @param string $identifier Course idnumber or shortname.
     * @return int
     */
    protected function get_courseid(string $identifier): int {
        global $DB;

        $courseid = $DB->get_field('course', 'id', ['idnumber' => $identifier]);
        if (!$courseid) {
            $courseid = $DB->get_field('course', 'id', ['shortname' => $identifier]);
        }
        if (!$courseid) {
            throw new coding_exception("Course with idnumber or shortname '{$identifier}' does not exist.");
        }
        return (int) $courseid;
    }
}
