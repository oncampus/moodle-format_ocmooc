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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/format/ocmooc/lib.php');

/**
 * Tests for the format class and the callbacks in lib.php.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\format_ocmooc::class)]
final class format_ocmooc_test extends \advanced_testcase {
    /** @var \stdClass Course without sections besides section 0. */
    private \stdClass $course;

    /** @var \format_ocmooc Format instance of the course. */
    private \format_ocmooc $format;

    /** @var array Chapters and lections as created by the generator. */
    private array $structure;

    /**
     * Create a course with chapter 1 (two lections) and chapter 2 (one lection).
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['format' => 'ocmooc', 'numsections' => 0]);
        $generator = $this->getDataGenerator()->get_plugin_generator('format_ocmooc');
        $this->structure = $generator->create_structure($this->course, [2, 1]);
        $this->format = course_get_format($this->course->id);
    }

    /**
     * Get a section by its id.
     *
     * @param int $id Section id.
     * @return \section_info
     */
    private function section(int $id): \section_info {
        return get_fast_modinfo($this->course->id)->get_section_info_by_id($id, MUST_EXIST);
    }

    /**
     * The format declares the features the course editor relies on.
     */
    public function test_feature_flags(): void {
        $this->assertTrue($this->format->uses_sections());
        $this->assertTrue($this->format->uses_course_index());
        $this->assertTrue($this->format->supports_components());
        $this->assertTrue($this->format->supports_news());
        $this->assertTrue($this->format->supports_ajax()->capable);
        $this->assertFalse($this->format->uses_indentation());
        $this->assertTrue($this->format->can_delete_section(1));
    }

    /**
     * The section manager is created once per format instance.
     */
    public function test_get_section_manager_returns_same_instance(): void {
        $manager = $this->format->get_section_manager();

        $this->assertInstanceOf(sections::class, $manager);
        $this->assertSame($manager, $this->format->get_section_manager());
    }

    /**
     * Unnamed sections get a name from their type and position.
     */
    public function test_get_default_section_name(): void {
        $chapter = get_string('chapter', 'format_ocmooc');
        $lection = get_string('lection', 'format_ocmooc');

        $this->assertSame(
            get_string('rootsection', 'format_ocmooc'),
            $this->format->get_default_section_name($this->section(
                (int) get_fast_modinfo($this->course->id)->get_section_info(0)->id
            ))
        );
        $this->assertSame($chapter . ' 1', $this->format->get_default_section_name($this->section($this->structure[0]['id'])));
        $this->assertSame($chapter . ' 2', $this->format->get_default_section_name($this->section($this->structure[1]['id'])));
        $name = fn(int $id) => $this->format->get_default_section_name($this->section($id));
        $this->assertSame($lection . ' 1', $name($this->structure[0]['lections'][0]));
        $this->assertSame($lection . ' 2', $name($this->structure[0]['lections'][1]));
        $this->assertSame($lection . ' 1', $name($this->structure[1]['lections'][0]));
    }

    /**
     * A custom section name wins over the default name.
     */
    public function test_get_section_name_prefers_custom_name(): void {
        global $DB;

        $id = $this->structure[0]['id'];
        $this->assertSame(
            $this->format->get_default_section_name($this->section($id)),
            $this->format->get_section_name($this->section($id))
        );

        $DB->set_field('course_sections', 'name', 'Introduction', ['id' => $id]);
        rebuild_course_cache($this->course->id, true);

        $this->assertSame('Introduction', $this->format->get_section_name($this->section($id)));
    }

    /**
     * Sections store their parent and depth as hidden options.
     */
    public function test_section_format_options(): void {
        $options = $this->format->section_format_options();

        $this->assertSame(0, $options['parent']['default']);
        $this->assertSame(0, $options['depth']['default']);
        $this->assertSame('hidden', $options['parent']['element_type']);
        $this->assertSame(PARAM_INT, $options['parent']['type']);
    }

    /**
     * The certificate percentage is the only course option and has a label in the edit form.
     */
    public function test_course_format_options(): void {
        $options = $this->format->course_format_options();
        $this->assertSame(['certpercentage'], array_keys($options));
        $this->assertSame(0, $options['certpercentage']['default']);

        $editoptions = $this->format->course_format_options(true);
        $this->assertArrayHasKey('label', $editoptions['certpercentage']);
        $this->assertSame('certpercentage', $editoptions['certpercentage']['help']);
    }

    /**
     * View URLs carry the chapter and lection numbers.
     */
    public function test_get_view_url(): void {
        global $USER;
        $USER->editing = 0;

        $url = $this->format->get_view_url($this->section($this->structure[0]['lections'][1]));
        $this->assertStringEndsWith('/course/view.php', $url->get_path());
        $this->assertEquals($this->course->id, $url->get_param('id'));
        $this->assertEquals(1, $url->get_param('chapter'));
        $this->assertEquals(2, $url->get_param('lection'));

        $url = $this->format->get_view_url($this->section($this->structure[1]['lections'][0]));
        $this->assertEquals(2, $url->get_param('chapter'));
        $this->assertEquals(1, $url->get_param('lection'));

        $url = $this->format->get_view_url($this->section($this->structure[1]['id']));
        $this->assertEquals(2, $url->get_param('chapter'));
        $this->assertEquals(1, $url->get_param('lection'));

        $url = $this->format->get_view_url(0);
        $this->assertNull($url->get_param('chapter'));
    }

    /**
     * Section titles can be edited in place.
     */
    public function test_inplace_editable_updates_section_name(): void {
        global $DB;

        $id = $this->structure[0]['lections'][0];

        $result = format_ocmooc_inplace_editable('sectionname', $id, 'Edited title');

        $this->assertInstanceOf(\core\output\inplace_editable::class, $result);
        $this->assertSame('Edited title', $DB->get_field('course_sections', 'name', ['id' => $id]));
    }

    /**
     * Other item types and sections of other formats are not handled.
     */
    public function test_inplace_editable_rejects_unknown_input(): void {
        $this->assertNull(format_ocmooc_inplace_editable('other', $this->structure[0]['id'], 'Name'));

        $topics = $this->getDataGenerator()->create_course(['format' => 'topics', 'numsections' => 1]);
        $sectionid = get_fast_modinfo($topics->id)->get_section_info(1)->id;
        $this->expectException(\dml_missing_record_exception::class);
        format_ocmooc_inplace_editable('sectionname', $sectionid, 'Name');
    }

    /**
     * Only users who may edit the format see the settings links in the course navigation.
     */
    public function test_extend_navigation_course_requires_capability(): void {
        $context = \context_course::instance($this->course->id);

        $manager = $this->getDataGenerator()->create_and_enrol($this->course, 'manager');
        $this->setUser($manager);
        $node = \navigation_node::create('Course');
        format_ocmooc_extend_navigation_course($node, $this->course, $context);
        $this->assertSame(2, $node->children->count());

        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $node = \navigation_node::create('Course');
        format_ocmooc_extend_navigation_course($node, $this->course, $context);
        $this->assertSame(0, $node->children->count());
    }

    /**
     * Courses in other formats get no settings links.
     */
    public function test_extend_navigation_course_ignores_other_formats(): void {
        $topics = $this->getDataGenerator()->create_course(['format' => 'topics']);
        $node = \navigation_node::create('Course');

        format_ocmooc_extend_navigation_course($node, $topics, \context_course::instance($topics->id));

        $this->assertSame(0, $node->children->count());
    }
}
