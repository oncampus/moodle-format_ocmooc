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
 * Behat steps and page resolvers for the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Behat steps and page resolvers for the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_format_ocmooc extends behat_base {
    /**
     * Enable the guest access enrolment method of a course.
     *
     * @Given the format_ocmooc course :identifier allows guest access
     * @param string $identifier Course idnumber or shortname.
     */
    public function the_format_ocmooc_course_allows_guest_access(string $identifier): void {
        global $DB;

        $courseid = $this->get_ocmooc_course_id($identifier);
        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => 'guest'], '*', MUST_EXIST);
        enrol_get_plugin('guest')->update_status($instance, ENROL_INSTANCE_ENABLED);
    }

    /**
     * Resolve page instance URLs for "I am on the "<identifier>" "format_ocmooc > <type>" page".
     *
     * The identifier is the course idnumber (or shortname). The "Lection" page expects
     * "<course> > <chapter number> > <lection number>".
     *
     * @param string $type Page type.
     * @param string $identifier Course identifier.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        $parts = array_map('trim', explode('>', $identifier));
        $courseid = $this->get_ocmooc_course_id($parts[0]);
        $params = ['courseid' => $courseid];

        switch (strtolower($type)) {
            case 'participants':
                return new moodle_url('/course/format/ocmooc/views/participants.php', $params);
            case 'social':
                return new moodle_url('/course/format/ocmooc/views/social.php', $params);
            case 'badges':
                return new moodle_url('/course/format/ocmooc/views/badges.php', $params);
            case 'forum list':
                return new moodle_url('/course/format/ocmooc/views/forumlist.php', $params);
            case 'edit participants':
                return new moodle_url('/course/format/ocmooc/edit/participants.php', $params);
            case 'edit social':
                return new moodle_url('/course/format/ocmooc/edit/social.php', $params);
            case 'lection':
                if (count($parts) !== 3) {
                    throw new Exception('Use "<course> > <chapter> > <lection>" as identifier for the Lection page.');
                }
                return new moodle_url('/course/view.php', [
                    'id' => $courseid,
                    'chapter' => (int) $parts[1],
                    'lection' => (int) $parts[2],
                ]);
            default:
                throw new Exception('Unrecognised format_ocmooc page type "' . $type . '".');
        }
    }

    /**
     * Resolve a course id from its idnumber or shortname.
     *
     * @param string $identifier Course idnumber or shortname.
     * @return int
     */
    protected function get_ocmooc_course_id(string $identifier): int {
        global $DB;

        $courseid = $DB->get_field('course', 'id', ['idnumber' => $identifier]);
        if (!$courseid) {
            $courseid = $DB->get_field('course', 'id', ['shortname' => $identifier]);
        }
        if (!$courseid) {
            throw new Exception('Course with idnumber or shortname "' . $identifier . '" does not exist.');
        }
        return (int) $courseid;
    }
}
