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

use format_ocmooc\courseformat\stateactions;
use format_ocmooc\courseformat\stateupdates;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the course editor state actions of the OC MOOC course format.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(stateactions::class)]
final class stateactions_test extends \advanced_testcase {
    /** @var \stdClass Course without sections besides section 0. */
    private \stdClass $course;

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
    }

    /**
     * Create the state updates object for the course.
     *
     * @return stateupdates
     */
    private function updates(): stateupdates {
        return new stateupdates(course_get_format($this->course->id));
    }

    /**
     * Get the section ids ordered by section number, without section 0.
     *
     * @return int[]
     */
    private function ordered_ids(): array {
        $sections = get_fast_modinfo($this->course->id)->get_section_info_all();
        return array_map(fn($section) => (int) $section->id, array_slice($sections, 1));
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
     * A chapter moved onto a later chapter is placed behind it.
     */
    public function test_chapter_move_forward(): void {
        $s = $this->generator->create_structure($this->course, [0, 0, 0]);

        (new stateactions())->chapter_move($this->updates(), $this->course, [$s[0]['id']], $s[1]['id']);

        $this->assertEquals([$s[1]['id'], $s[0]['id'], $s[2]['id']], $this->ordered_ids());
    }

    /**
     * A chapter moved onto an earlier chapter is placed before it.
     */
    public function test_chapter_move_backward(): void {
        $s = $this->generator->create_structure($this->course, [0, 0, 0]);

        (new stateactions())->chapter_move($this->updates(), $this->course, [$s[2]['id']], $s[0]['id']);

        $this->assertEquals([$s[2]['id'], $s[0]['id'], $s[1]['id']], $this->ordered_ids());
    }

    /**
     * A lection moved onto a later lection of its chapter ends up behind it.
     */
    public function test_lection_move_within_chapter(): void {
        $s = $this->generator->create_structure($this->course, [2]);

        (new stateactions())->lection_move($this->updates(), $this->course, [$s[0]['lections'][0]], $s[0]['lections'][1]);

        $this->assertEquals(
            [$s[0]['id'], $s[0]['lections'][1], $s[0]['lections'][0]],
            $this->ordered_ids()
        );
    }

    /**
     * A lection moved to a chapter becomes its first lection.
     */
    public function test_lection_move_to_chapter(): void {
        $s = $this->generator->create_structure($this->course, [1, 1]);

        (new stateactions())->lection_move_to_chapter($this->updates(), $this->course, [$s[0]['lections'][0]], $s[1]['id']);

        $this->assertEquals(
            [$s[0]['id'], $s[1]['id'], $s[0]['lections'][0], $s[1]['lections'][0]],
            $this->ordered_ids()
        );
        $chapter = $this->section($s[1]['id']);
        $this->assertEquals($chapter->section, $this->section($s[0]['lections'][0])->parent);
        $this->assertEquals($chapter->section, $this->section($s[1]['lections'][0])->parent);
    }

    /**
     * Deleting a chapter removes its lections too.
     */
    public function test_section_delete_removes_children(): void {
        $s = $this->generator->create_structure($this->course, [2, 0]);

        (new stateactions())->section_delete($this->updates(), $this->course, [$s[0]['id']]);

        $this->assertEquals([$s[1]['id']], $this->ordered_ids());
    }

    /**
     * An empty list of ids deletes nothing.
     */
    public function test_section_delete_without_ids(): void {
        $this->generator->create_structure($this->course, [1]);

        (new stateactions())->section_delete($this->updates(), $this->course, []);

        $this->assertCount(2, $this->ordered_ids());
    }

    /**
     * The lections of a chapter are found by their parent.
     */
    public function test_get_lections_by_chapter(): void {
        $s = $this->generator->create_structure($this->course, [2, 1]);
        $modinfo = get_fast_modinfo($this->course->id);

        $lections = (new stateactions())->get_lections_by_chapter($modinfo, $this->section($s[0]['id']));

        $this->assertEqualsCanonicalizing($s[0]['lections'], array_map(fn($section) => (int) $section->id, $lections));
    }

    /**
     * Moving sections requires the capability to move sections.
     */
    public function test_chapter_move_requires_capability(): void {
        $s = $this->generator->create_structure($this->course, [0, 0]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        (new stateactions())->chapter_move($this->updates(), $this->course, [$s[0]['id']], $s[1]['id']);
    }
}
