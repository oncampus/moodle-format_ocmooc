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

use PHPUnit\Framework\Attributes\CoversFunction;

/**
 * Tests for the H5P grade and progress functions of the OC MOOC course format.
 *
 * The tests are skipped when mod_hvp is not installed.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('setgrade')]
#[CoversFunction('get_progress')]
final class locallib_test extends \advanced_testcase {
    /** @var \stdClass Course with one chapter and one lection (section 2). */
    private \stdClass $course;

    /** @var \stdClass Enrolled student. */
    private \stdClass $student;

    /** @var array Chapters and lections of the course. */
    private array $structure;

    /** @var int Id of the H5P library used by all test content. */
    private int $libraryid;

    /**
     * Create the course and a student, or skip when mod_hvp is missing.
     */
    protected function setUp(): void {
        global $CFG, $DB;

        parent::setUp();
        $this->resetAfterTest();
        if (\core_component::get_component_directory('mod_hvp') === null) {
            $this->markTestSkipped('mod_hvp is not installed.');
        }
        require_once($CFG->dirroot . '/course/format/ocmooc/locallib.php');
        require_once($CFG->dirroot . '/mod/hvp/lib.php');

        $this->course = $this->getDataGenerator()->create_course([
            'format' => 'ocmooc', 'numsections' => 0, 'enablecompletion' => 1,
        ]);
        $this->structure = $this->getDataGenerator()->get_plugin_generator('format_ocmooc')
            ->create_structure($this->course, [1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability(
            'mod/hvp:saveresults',
            CAP_ALLOW,
            $roleid,
            \context_course::instance($this->course->id)->id,
            true
        );
        $this->libraryid = $DB->insert_record('hvp_libraries', (object) [
            'machine_name' => 'H5P.Test', 'title' => 'Test library', 'major_version' => 1, 'minor_version' => 0,
            'patch_version' => 0, 'runnable' => 1, 'embed_types' => 'div', 'semantics' => '[]',
        ]);
        $this->setUser($this->student);
    }

    /**
     * Create an H5P activity with its grade item in the lection.
     *
     * @param string $name Activity name.
     * @param int $completion Completion tracking mode.
     * @param int $visible Whether the activity is visible.
     * @return \stdClass The hvp record with the course module id in cmid.
     */
    private function create_hvp(
        string $name,
        int $completion = COMPLETION_TRACKING_AUTOMATIC,
        int $visible = 1
    ): \stdClass {
        global $DB;

        $hvp = (object) [
            'course' => $this->course->id, 'name' => $name, 'intro' => '', 'introformat' => FORMAT_HTML,
            'json_content' => '{}', 'embed_type' => 'div', 'disable' => 0, 'main_library_id' => $this->libraryid,
            'slug' => 'test', 'timecreated' => time(), 'timemodified' => time(),
        ];
        $hvp->id = $DB->insert_record('hvp', $hvp);

        $cm = (object) [
            'course' => $this->course->id,
            'module' => $DB->get_field('modules', 'id', ['name' => 'hvp'], MUST_EXIST),
            'instance' => $hvp->id,
            'section' => 0,
            'visible' => $visible,
            'completion' => $completion,
        ];
        $hvp->cmid = add_course_module($cm);
        course_add_cm_to_section($this->course->id, $hvp->cmid, 2);

        $hvp->cmidnumber = '';
        hvp_grade_item_update($hvp);
        return $hvp;
    }

    /**
     * Write a grade of the student directly to the gradebook.
     *
     * @param \stdClass $hvp H5P activity.
     * @param float $score Grade out of 100.
     */
    private function set_grade(\stdClass $hvp, float $score): void {
        grade_update(
            'mod/hvp',
            $this->course->id,
            'mod',
            'hvp',
            $hvp->id,
            0,
            [$this->student->id => ['userid' => $this->student->id, 'rawgrade' => $score]],
            ['itemname' => $hvp->name]
        );
    }

    /**
     * Read the grade of the student from the gradebook.
     *
     * @param \stdClass $hvp H5P activity.
     * @return float|null
     */
    private function get_grade(\stdClass $hvp): ?float {
        $info = grade_get_grades($this->course->id, 'mod', 'hvp', $hvp->id, $this->student->id);
        $grade = $info->items[0]->grades[$this->student->id]->grade;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * Unknown content ids return an empty result.
     */
    public function test_setgrade_with_unknown_content(): void {
        $this->assertSame(['sectionId' => '', 'percentage' => 0], \setgrade(999999, 50, 100));
    }

    /**
     * Without the capability to save results nothing is stored.
     */
    public function test_setgrade_requires_capability(): void {
        global $DB;

        $hvp = $this->create_hvp('Quiz');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability(
            'mod/hvp:saveresults',
            CAP_PREVENT,
            $roleid,
            \context_course::instance($this->course->id)->id,
            true
        );

        $result = \setgrade($hvp->id, 60, 100);

        $this->assertSame(0, $result['percentage']);
        $this->assertNull($this->get_grade($hvp));
    }

    /**
     * A first result is stored and the progress of the lection is returned.
     */
    public function test_setgrade_stores_first_result(): void {
        $hvp = $this->create_hvp('Quiz');

        $result = \setgrade($hvp->id, 60, 100);

        $this->assertEquals(60, $this->get_grade($hvp));
        $this->assertEquals(60, $result['percentage']);
        $this->assertEquals(
            get_fast_modinfo($this->course->id)->get_cm($hvp->cmid)->section,
            $result['sectionId']
        );
    }

    /**
     * A better result replaces the stored one.
     */
    public function test_setgrade_keeps_the_better_result(): void {
        $hvp = $this->create_hvp('Quiz');
        \setgrade($hvp->id, 60, 100);

        \setgrade($hvp->id, 80, 100);
        $this->assertEquals(80, $this->get_grade($hvp));

        $result = \setgrade($hvp->id, 40, 100);
        $this->assertEquals(80, $this->get_grade($hvp));
        $this->assertSame(0, $result['percentage']);
    }

    /**
     * The same result again returns the current progress and changes nothing.
     */
    public function test_setgrade_with_equal_result_returns_progress(): void {
        $hvp = $this->create_hvp('Quiz');
        \setgrade($hvp->id, 60, 100);

        $result = \setgrade($hvp->id, 60, 100);

        $this->assertEquals(60, $result['percentage']);
        $this->assertEquals(60, $this->get_grade($hvp));
    }

    /**
     * A section without activities has no progress.
     */
    public function test_get_progress_without_activities(): void {
        $this->assertFalse(\get_progress($this->course->id, $this->structure[0]['id']));
    }

    /**
     * The progress is the average of the grades of all tracked activities.
     */
    public function test_get_progress_averages_activities(): void {
        $first = $this->create_hvp('First');
        $second = $this->create_hvp('Second');
        $this->set_grade($first, 100);
        $this->set_grade($second, 50);
        $sectionid = get_fast_modinfo($this->course->id)->get_cm($first->cmid)->section;

        $progress = \get_progress($this->course->id, $sectionid);

        $this->assertEquals(75, $progress['percentage']);
        $this->assertEquals($sectionid, $progress['sectionId']);
    }

    /**
     * Activities without completion tracking do not count.
     */
    public function test_get_progress_skips_untracked_activities(): void {
        $tracked = $this->create_hvp('Tracked');
        $untracked = $this->create_hvp('Untracked', COMPLETION_TRACKING_NONE);
        $this->set_grade($tracked, 100);
        $this->set_grade($untracked, 0);
        $sectionid = get_fast_modinfo($this->course->id)->get_cm($tracked->cmid)->section;

        $this->assertEquals(100, \get_progress($this->course->id, $sectionid)['percentage']);
    }

    /**
     * Hidden activities do not count.
     */
    public function test_get_progress_skips_hidden_activities(): void {
        $visible = $this->create_hvp('Visible');
        $hidden = $this->create_hvp('Hidden', COMPLETION_TRACKING_AUTOMATIC, 0);
        $this->set_grade($visible, 100);
        $this->set_grade($hidden, 0);
        $sectionid = get_fast_modinfo($this->course->id)->get_cm($visible->cmid)->section;

        $this->assertEquals(100, \get_progress($this->course->id, $sectionid)['percentage']);
    }

    /**
     * Activities that are being deleted do not count.
     */
    public function test_get_progress_skips_activities_in_deletion(): void {
        global $DB;

        $kept = $this->create_hvp('Kept');
        $deleted = $this->create_hvp('Deleted');
        $this->set_grade($kept, 100);
        $this->set_grade($deleted, 0);
        $DB->set_field('grade_items', 'itemname', '[Deletion in progress] Deleted', [
            'itemmodule' => 'hvp', 'iteminstance' => $deleted->id,
        ]);
        $sectionid = get_fast_modinfo($this->course->id)->get_cm($kept->cmid)->section;

        $this->assertEquals(100, \get_progress($this->course->id, $sectionid)['percentage']);
    }
}
