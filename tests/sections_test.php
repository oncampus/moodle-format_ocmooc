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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the section manager of the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(sections::class)]
final class sections_test extends \advanced_testcase {
    /** @var \stdClass Course without sections besides section 0. */
    private \stdClass $course;

    /** @var sections Section manager of the course. */
    private sections $manager;

    /** @var \format_ocmooc_generator Plugin data generator. */
    private \format_ocmooc_generator $generator;

    /**
     * Create an empty OC MOOC course and log in as admin.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course(['format' => 'ocmooc', 'numsections' => 0]);
        $this->generator = $this->getDataGenerator()->get_plugin_generator('format_ocmooc');
        $this->manager = new sections($this->course->id);
    }

    /**
     * Get all sections of the course with fresh course info.
     *
     * @return \section_info[]
     */
    private function all_sections(): array {
        return get_fast_modinfo($this->course->id)->get_section_info_all();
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
     * Get the section ids ordered by section number, without section 0.
     *
     * @return int[]
     */
    private function ordered_ids(): array {
        return array_map(fn($section) => (int) $section->id, array_slice($this->all_sections(), 1));
    }

    /**
     * Chapters are appended and numbered one after the other.
     */
    public function test_add_chapter_returns_chapter_index(): void {
        $this->assertSame(1, $this->manager->add_chapter());
        $this->assertSame(2, $this->manager->add_chapter());
        $this->assertCount(3, $this->all_sections());
    }

    /**
     * Lections are appended to their chapter and know their parent.
     */
    public function test_add_lection_appends_to_chapter(): void {
        $this->manager->add_chapter();

        $this->assertSame([1, 1], $this->manager->add_lection(1));
        $this->assertSame([1, 2], $this->manager->add_lection(1));

        $modinfo = get_fast_modinfo($this->course->id);
        $this->assertEquals(0, $modinfo->get_section_info(1)->parent);
        $this->assertEquals(1, $modinfo->get_section_info(2)->parent);
        $this->assertEquals(1, $modinfo->get_section_info(3)->parent);
    }

    /**
     * A new lection shifts later chapters and keeps their lections attached.
     */
    public function test_add_lection_renumbers_parents_of_later_chapters(): void {
        $structure = $this->generator->create_structure($this->course, [0, 1]);

        $this->manager->add_lection(1);

        $chapter = $this->section($structure[1]['id']);
        $lection = $this->section($structure[1]['lections'][0]);
        $this->assertEquals(3, $chapter->section);
        $this->assertEquals(4, $lection->section);
        $this->assertEquals($chapter->section, $lection->parent);
    }

    /**
     * Chapters can be moved before another chapter.
     */
    public function test_move_chapter_before_another_chapter(): void {
        $structure = $this->generator->create_structure($this->course, [0, 0]);

        $this->assertSame(1, $this->manager->move_section(2, 0, 1));

        $this->assertEquals([$structure[1]['id'], $structure[0]['id']], $this->ordered_ids());
    }

    /**
     * Lections can be moved to the end of another chapter.
     */
    public function test_move_lection_to_another_chapter(): void {
        $structure = $this->generator->create_structure($this->course, [1, 0]);

        $this->manager->move_section(2, 3);

        $chapter = $this->section($structure[1]['id']);
        $lection = $this->section($structure[0]['lections'][0]);
        $this->assertEquals(2, $chapter->section);
        $this->assertEquals(3, $lection->section);
        $this->assertEquals($chapter->section, $lection->parent);
    }

    /**
     * Provider for can_move_section_to with the structure chapter 1 (lection 2), chapter 3.
     *
     * @return array
     */
    public static function can_move_provider(): array {
        return [
            'lection to another chapter' => [2, 3, null, true],
            'chapter before another chapter' => [3, 0, 1, true],
            'chapter into a chapter' => [1, 3, null, false],
            'section into itself' => [2, 2, null, false],
            'chapter into its own lection' => [1, 2, null, false],
            'before is not a sibling' => [2, 3, 1, false],
            'before itself' => [3, 0, 3, false],
            'unknown section' => [99, 0, null, false],
        ];
    }

    /**
     * The hierarchy rules decide whether a section can be moved.
     *
     * @param int $section Section number to move.
     * @param int $parent Section number of the new parent.
     * @param int|null $before Section number to insert before.
     * @param bool $expected Whether the move is allowed.
     */
    #[DataProvider('can_move_provider')]
    public function test_can_move_section_to(int $section, int $parent, ?int $before, bool $expected): void {
        $this->generator->create_structure($this->course, [1, 0]);

        $this->assertSame($expected, $this->manager->can_move_section_to($section, $parent, $before));
    }

    /**
     * Users without the update capability cannot move sections.
     */
    public function test_can_move_section_to_requires_capability(): void {
        $this->generator->create_structure($this->course, [1, 0]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);

        $this->assertFalse($this->manager->can_move_section_to(2, 3));
    }

    /**
     * Deleting a chapter removes its lections and activities.
     */
    public function test_delete_section_with_children(): void {
        global $DB;

        $structure = $this->generator->create_structure($this->course, [2, 0]);
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id, 'section' => 2]);

        [$sectionids, $cmids] = $this->manager->delete_section_with_children($this->section($structure[0]['id']));

        $expected = array_merge([$structure[0]['id']], $structure[0]['lections']);
        $this->assertEqualsCanonicalizing($expected, $sectionids);
        $this->assertContains((int) $page->cmid, array_map('intval', $cmids));
        foreach ($expected as $id) {
            $this->assertFalse($DB->record_exists('course_sections', ['id' => $id]));
        }
        // Deleted at once, or marked for deletion in the background.
        $this->assertContains($DB->get_field('course_modules', 'deletioninprogress', ['id' => $page->cmid]), [false, 1, '1']);
        $this->assertEquals([$structure[1]['id']], $this->ordered_ids());
        $this->assertEquals(1, $this->section($structure[1]['id'])->section);
    }

    /**
     * Section 0 cannot be deleted.
     */
    public function test_delete_section_zero_does_nothing(): void {
        $this->generator->create_structure($this->course, [0]);

        $result = $this->manager->delete_section_with_children($this->section(
            (int) get_fast_modinfo($this->course->id)->get_section_info(0)->id
        ));

        $this->assertSame([[], []], $result);
        $this->assertCount(2, $this->all_sections());
    }

    /**
     * Subsections are the lections of one chapter, keyed by section number.
     */
    public function test_get_subsections(): void {
        $this->generator->create_structure($this->course, [2, 1]);

        $this->assertSame([2, 3], array_keys($this->manager->get_subsections(1)));
        $this->assertSame([5], array_keys($this->manager->get_subsections(4)));
        $this->assertSame([], $this->manager->get_subsections(2));
    }

    /**
     * Only lections have a chapter as parent.
     */
    public function test_section_has_parent(): void {
        $this->generator->create_structure($this->course, [1, 0]);

        $this->assertTrue($this->manager->section_has_parent(2, 1));
        $this->assertFalse($this->manager->section_has_parent(2, 3));
        $this->assertFalse($this->manager->section_has_parent(1, 3));
        $this->assertFalse($this->manager->section_has_parent(0, 1));
        $this->assertFalse($this->manager->section_has_parent(null, 1));
    }

    /**
     * Chapter numbers count chapters only.
     */
    public function test_get_chapter_no_from_number(): void {
        $this->generator->create_structure($this->course, [1, 0, 0]);

        $this->assertSame(1, $this->manager->get_chapter_no_from_number(1));
        $this->assertSame(2, $this->manager->get_chapter_no_from_number(3));
        $this->assertSame(3, $this->manager->get_chapter_no_from_number(4));
        $this->assertSame(1, $this->manager->get_chapter_no_from_number(0));
        $this->assertSame(0, $this->manager->get_chapter_no_from_number(-1));
        $this->assertSame(0, $this->manager->get_chapter_no_from_number('abc'));
    }

    /**
     * Lection numbers count the lections of one chapter only.
     */
    public function test_get_lection_no_from_number(): void {
        $this->generator->create_structure($this->course, [3, 2]);

        $this->assertSame(1, $this->manager->get_lection_no_from_number(1, 2));
        $this->assertSame(3, $this->manager->get_lection_no_from_number(1, 4));
        $this->assertSame(1, $this->manager->get_lection_no_from_number(5, 6));
        $this->assertSame(2, $this->manager->get_lection_no_from_number(5, 7));
        $this->assertSame(0, $this->manager->get_lection_no_from_number(-1, 2));
    }

    /**
     * The previous chapter is the chapter before the given one.
     */
    public function test_get_chapter_before(): void {
        $this->generator->create_structure($this->course, [0, 0, 0]);

        $this->assertNull($this->manager->get_chapter_before(1));
        $this->assertEquals(2, $this->manager->get_chapter_before(3)->section);
    }

    /**
     * Section numbers of null and empty strings cannot be resolved.
     */
    public function test_resolve_section_number(): void {
        $this->assertNull($this->manager->resolve_section_number(null));
        $this->assertNull($this->manager->resolve_section_number(''));
        $this->assertSame(3, $this->manager->resolve_section_number('3'));
        $this->assertSame(0, $this->manager->resolve_section_number(0));
    }
}
