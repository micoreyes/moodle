<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_wiki;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Request handling in the wiki page scripts.
 *
 * @package    mod_wiki
 * @category   test
 * @copyright  2026 Moodle contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class page_request_test extends \advanced_testcase {
    /**
     * A noncanonical page ID should resolve to the integer ID before lookup and logging.
     *
     * @param string $script Entry point
     * @param string $expected Text identifying the rendered response
     * @param string|null $eventclass Expected page view event, if any
     */
    #[DataProvider('page_request_provider')]
    public function test_integer_page_id(string $script, string $expected, ?string $eventclass): void {
        global $CFG, $DB, $PAGE, $USER;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $wiki = $generator->create_module('wiki', ['course' => $course->id]);
        $fixture = $generator->get_plugin_generator('mod_wiki')->create_first_page($wiki, ['content' => 'First revision']);
        $version = wiki_get_current_version($fixture->id);
        wiki_save_page($fixture, 'Second revision', $USER->id);
        $context = \context_module::instance($wiki->cmid);
        wiki_add_comment($context, $fixture->id, 'A wiki comment', 'html');
        $comments = wiki_get_comments($context->id, $fixture->id);

        $_GET = [
            'pageid' => $fixture->id . '.5',
            'versionid' => $version->id,
            'compare' => 1,
            'comparewith' => 2,
            'action' => 'delete',
            'commentid' => reset($comments)->id,
        ];
        $PAGE->set_url('/mod/wiki/' . $script, $_GET);
        $sink = $this->redirectEvents();
        $this->expectOutputRegex('/' . preg_quote($expected, '/') . '/');
        $cwd = getcwd();
        try {
            chdir(__DIR__ . '/..');
            require($script);
        } finally {
            chdir($cwd);
        }

        if ($eventclass !== null) {
            $events = array_filter($sink->get_events(), static fn ($event) => $event instanceof $eventclass);
            $this->assertCount(1, $events);
            $this->assertSame((string) $fixture->id, (string) reset($events)->objectid);
        }
    }

    /**
     * Page request test provider.
     *
     * @return array Wiki entry points, response markers and page view events
     */
    public static function page_request_provider(): array {
        return [
            'history' => ['history.php', 'Compare selected', event\page_history_viewed::class],
            'version' => ['viewversion.php', 'First revision', event\page_version_viewed::class],
            'diff' => ['diff.php', 'Comparing version 1 with version 2', event\page_diff_viewed::class],
            'comments' => ['comments.php', 'A wiki comment', event\comments_viewed::class],
            'comment confirmation' => ['instancecomments.php', 'Are you sure you want to delete the comment?', null],
        ];
    }
}
