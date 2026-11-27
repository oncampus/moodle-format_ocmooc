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

use format_ocmooc\local\h5plazy;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the lazy loading of embedded H5P content in the editing view.
 *
 * @package    format_ocmooc
 * @category   test
 * @copyright  2026 oncampus GmbH <support@oncampus.de>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(h5plazy::class)]
final class h5plazy_test extends \advanced_testcase {
    /** @var string Address of an embedded H5P content. */
    private const EMBED = 'https://example.com/mod/hvp/embed.php?id=5';

    /**
     * Process HTML with the renderer of the current page.
     *
     * @param string $html Rendered course content.
     * @return string
     */
    private function process(string $html): string {
        global $PAGE;

        $this->resetAfterTest();
        return h5plazy::process($html, $PAGE->get_renderer('core'));
    }

    /**
     * Content without H5P embeds is returned unchanged.
     */
    public function test_content_without_embeds_is_unchanged(): void {
        $html = '<p>Text</p><iframe src="https://www.youtube.com/embed/abc"></iframe>';

        $this->assertSame($html, $this->process($html));
    }

    /**
     * An embedded H5P iframe is replaced by a placeholder with a load button.
     */
    public function test_embed_is_replaced_by_placeholder(): void {
        $output = $this->process('<p>Intro</p><iframe src="' . self::EMBED . '" width="400"></iframe>');

        $this->assertStringContainsString('<p>Intro</p>', $output);
        $this->assertStringContainsString('class="h5p-lazy-frame" hidden data-src="' . self::EMBED . '"', $output);
        $this->assertStringNotContainsString(' src="' . self::EMBED . '"', $output);
        $this->assertStringContainsString('data-action="h5plazy-load"', $output);
        $this->assertStringContainsString(get_string('h5plazy_notice', 'format_ocmooc'), $output);
        $this->assertStringContainsString(get_string('h5plazy_load', 'format_ocmooc'), $output);
    }

    /**
     * An existing class attribute is kept and extended.
     */
    public function test_existing_class_is_kept(): void {
        $output = $this->process('<iframe class="h5p-iframe" src="' . self::EMBED . '"></iframe>');

        $this->assertStringContainsString(
            '<iframe hidden class="h5p-lazy-frame h5p-iframe" data-src="' . self::EMBED . '"',
            $output
        );
    }

    /**
     * Every embed gets its own placeholder and other iframes stay untouched.
     */
    public function test_only_h5p_iframes_are_replaced(): void {
        $youtube = '<iframe src="https://www.youtube.com/embed/abc"></iframe>';
        $output = $this->process(
            '<iframe src="' . self::EMBED . '"></iframe>' . $youtube . '<iframe src="' . self::EMBED . '&amp;x=1"></iframe>'
        );

        $this->assertSame(2, substr_count($output, 'data-region="h5p-lazy"'));
        $this->assertStringContainsString($youtube, $output);
    }

    /**
     * The resizer scripts of the embeds are removed.
     */
    public function test_resizer_script_is_removed(): void {
        $script = '<script src="https://example.com/mod/hvp/library/js/h5p-resizer.js" charset="UTF-8"></script>';

        $output = $this->process($script . '<iframe src="' . self::EMBED . '"></iframe>');

        $this->assertStringNotContainsString('h5p-resizer.js', $output);
        $this->assertStringContainsString('data-region="h5p-lazy"', $output);
    }
}
