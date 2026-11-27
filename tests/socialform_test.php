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

namespace format_ocmooc\forms;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the social link form of the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(socialform::class)]
final class socialform_test extends \advanced_testcase {
    /**
     * Submit the form with the given data and return the validated result.
     *
     * @param array $data Submitted values.
     * @return \stdClass|null Form data, null if validation failed.
     */
    private function submit(array $data): ?\stdClass {
        $this->resetAfterTest();
        socialform::mock_submit($data);
        $form = new socialform(new \moodle_url('/course/format/ocmooc/edit/social.php'), ['courseid' => 1]);
        return $form->get_data();
    }

    /**
     * A complete submission is accepted.
     */
    public function test_valid_submission_is_accepted(): void {
        $data = $this->submit(['title' => 'Course video', 'url' => 'https://www.example.com/v/1', 'type' => 'youtube']);

        $this->assertNotNull($data);
        $this->assertSame('Course video', $data->title);
        $this->assertSame('youtube', $data->type);
    }

    /**
     * A link without a title is rejected.
     */
    public function test_missing_title_is_rejected(): void {
        $this->assertNull($this->submit(['title' => '', 'url' => 'https://www.example.com/v/1', 'type' => 'youtube']));
    }

    /**
     * A link without an address is rejected.
     */
    public function test_missing_url_is_rejected(): void {
        $this->assertNull($this->submit(['title' => 'Course video', 'url' => '', 'type' => 'youtube']));
    }

    /**
     * A title longer than the database column is rejected.
     */
    public function test_too_long_title_is_rejected(): void {
        $this->assertNull($this->submit([
            'title' => str_repeat('a', 33),
            'url' => 'https://www.example.com/v/1',
            'type' => 'youtube',
        ]));
    }
}
