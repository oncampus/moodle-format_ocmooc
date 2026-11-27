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
 * Behat data generator for the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_format_ocmooc_generator extends behat_generator_base {
    /**
     * Get the list of creatable entities.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'lections' => [
                'singular' => 'lection',
                'datagenerator' => 'lection',
                'required' => ['course', 'section', 'chapter'],
            ],
            'social links' => [
                'singular' => 'social link',
                'datagenerator' => 'social_link',
                'required' => ['course', 'title', 'url', 'type'],
            ],
            'participant settings' => [
                'singular' => 'participant setting',
                'datagenerator' => 'participant_settings',
                'required' => ['course'],
            ],
            'locations' => [
                'singular' => 'location',
                'datagenerator' => 'location',
                'required' => ['city', 'latitude', 'longitude'],
            ],
        ];
    }
}
