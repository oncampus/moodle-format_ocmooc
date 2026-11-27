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
 * Tests for the social media links of the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(social::class)]
final class social_test extends \advanced_testcase {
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
     * Create the social object for the course.
     *
     * @return social
     */
    private function social(): social {
        $url = new \moodle_url('/course/format/ocmooc/edit/social.php', ['courseid' => $this->course->id]);
        return new social($this->course->id, $url);
    }

    /**
     * Create a social link for the course.
     *
     * @param string $title Link title.
     * @param string $url Link URL.
     * @param string $type Link type.
     */
    private function create_link(string $title, string $url, string $type = 'youtube'): void {
        $this->getDataGenerator()->get_plugin_generator('format_ocmooc')->create_social_link([
            'course' => $this->course->shortname,
            'title' => $title,
            'url' => $url,
            'type' => $type,
        ]);
    }

    /**
     * Saving the form stores a link for the course.
     */
    public function test_handle_data_stores_link(): void {
        global $DB;

        $before = time();
        $form = (object) ['title' => 'Course video', 'url' => 'https://www.example.com/v/1', 'type' => 'youtube'];

        $id = (new \ReflectionMethod(social::class, 'handle_data'))->invoke($this->social(), $form);

        $record = $DB->get_record('format_ocmooc_social', ['id' => $id], '*', MUST_EXIST);
        $this->assertEquals($this->course->id, $record->courseid);
        $this->assertSame('Course video', $record->title);
        $this->assertSame('https://www.example.com/v/1', $record->url);
        $this->assertSame('youtube', $record->type);
        $this->assertGreaterThanOrEqual($before, (int) $record->created);
        $this->assertGreaterThanOrEqual($before, (int) $record->updated);
    }

    /**
     * Courses know whether they have links, other courses are not affected.
     */
    public function test_has_content(): void {
        $other = $this->getDataGenerator()->create_course(['format' => 'ocmooc', 'numsections' => 0]);
        $this->assertFalse($this->social()->has_content());

        $this->create_link('Course video', 'https://www.example.com/v/1');

        $this->assertTrue($this->social()->has_content());
        $otherurl = new \moodle_url('/course/format/ocmooc/edit/social.php', ['courseid' => $other->id]);
        $this->assertFalse((new social($other->id, $otherurl))->has_content());
    }

    /**
     * The view lists the links of the course with their addresses.
     */
    public function test_render_view_lists_links(): void {
        $this->setAdminUser();
        $this->create_link('Course video', 'https://www.example.com/v/1');
        $this->create_link('Course group', 'https://www.example.com/g/1', 'linkedin');
        $other = $this->getDataGenerator()->create_course(['format' => 'ocmooc', 'numsections' => 0]);
        $this->getDataGenerator()->get_plugin_generator('format_ocmooc')->create_social_link([
            'course' => $other->shortname, 'title' => 'Other course link', 'url' => 'https://www.example.com/o', 'type' => 'xing',
        ]);

        ob_start();
        (new \ReflectionMethod(social::class, 'render_view_custom'))->invoke($this->social());
        $output = ob_get_clean();

        $this->assertStringContainsString('Course video', $output);
        $this->assertStringContainsString('href="https://www.example.com/v/1"', $output);
        $this->assertStringContainsString('Course group', $output);
        $this->assertStringNotContainsString('Other course link', $output);
    }

    /**
     * The overview table lists the links with their types.
     */
    public function test_render_overview_lists_links(): void {
        global $PAGE;

        $this->setAdminUser();
        $PAGE->set_url(new \moodle_url('/course/format/ocmooc/edit/social.php', ['courseid' => $this->course->id]));
        $this->create_link('Course video', 'https://www.example.com/v/1');

        ob_start();
        $this->social()->render_overview();
        $output = ob_get_clean();

        $this->assertStringContainsString(get_string('overview', 'format_ocmooc'), $output);
        $this->assertStringContainsString('Course video', $output);
        $this->assertStringContainsString('https://www.example.com/v/1', $output);
        $this->assertStringContainsString('youtube', $output);
    }
}
