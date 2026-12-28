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

namespace local_nit_pages;

/**
 * What search engines see of the pages and articles: one stable URL per language,
 * canonical and hreflang links, and the entries of the sitemap (theme/nit/sitemap.php).
 *
 * The URL of a language carries ?lang=xx. Moodle reads it on every request, with or
 * without a session, so that URL always serves that language; without it the language
 * depends on the visitor's session, browser or the site default.
 *
 * @package    local_nit_pages
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class seo {

    /** The languages pages and articles are written in. */
    private const LANGS = ['ar', 'en'];

    /**
     * The content languages whose language pack is installed (?lang= ignores the others).
     *
     * @return string[]
     */
    public static function languages(): array {
        return array_values(array_filter(self::LANGS,
            fn($lang) => get_string_manager()->translation_exists($lang, false)));
    }

    /**
     * The URL of a page in each language it exists in.
     *
     * @param \stdClass $page nit_pages row
     * @param string[]|null $langs null = languages()
     * @return array<string, string> language => URL; key '' (no language) when there is none
     */
    public static function page_urls(\stdClass $page, ?array $langs = null): array {
        $urls = [];
        foreach ($langs ?? self::languages() as $lang) {
            if (trim((string) $page->{'title_' . $lang}) !== '') {
                $slug = $page->{'slug_' . $lang} ?: ($page->slug_en ?: $page->slug_ar);
                $urls[$lang] = self::url('/local/nit_pages/page.php', ['p' => $slug ?: $page->id, 'lang' => $lang]);
            }
        }
        return $urls ?: ['' => self::url('/local/nit_pages/page.php', ['p' => $page->slug_en ?: $page->slug_ar ?: $page->id])];
    }

    /**
     * The URL of an article in each language it has a text in.
     *
     * @param \stdClass $article nit_articles row
     * @param string[]|null $langs null = languages()
     * @return array<string, string> language => URL; key '' (no language) when there is none
     */
    public static function article_urls(\stdClass $article, ?array $langs = null): array {
        $urls = [];
        foreach ($langs ?? self::languages() as $lang) {
            if (trim((string) $article->{'body_' . $lang}) !== '') {
                $urls[$lang] = self::url('/local/nit_pages/article.php', ['a' => $article->slug, 'lang' => $lang]);
            }
        }
        return $urls ?: ['' => self::url('/local/nit_pages/article.php', ['a' => $article->slug])];
    }

    /**
     * The language an article is shown in: the wanted one, or the other when it is only written in that.
     *
     * @param \stdClass $article
     * @param string $wanted ar | en
     * @return string ar | en
     */
    public static function article_language(\stdClass $article, string $wanted): string {
        $other = $wanted === 'ar' ? 'en' : 'ar';
        $has = fn($lang) => trim((string) $article->{'body_' . $lang}) !== '';
        return !$has($wanted) && $has($other) ? $other : $wanted;
    }

    /**
     * The canonical URL: the one of the language being shown.
     *
     * @param array $urls page_urls() or article_urls()
     * @param string $lang the language being shown
     * @return string
     */
    public static function canonical(array $urls, string $lang): string {
        return $urls[$lang] ?? reset($urls);
    }

    /**
     * The canonical link, and the hreflang links when there is more than one language.
     *
     * @param array $urls page_urls() or article_urls()
     * @param string $lang the language being shown
     * @return string HTML for the head
     */
    public static function head_links(array $urls, string $lang): string {
        global $CFG;
        $html = '<link rel="canonical" href="' . s(self::canonical($urls, $lang)) . '">' . "\n";
        if (count($urls) > 1) {
            $all = $urls + ['x-default' => $urls[$CFG->lang] ?? reset($urls)];
            foreach ($all as $code => $url) {
                $html .= '<link rel="alternate" hreflang="' . s($code) . '" href="' . s($url) . '">' . "\n";
            }
        }
        return $html;
    }

    /**
     * The pages and articles a visitor who is not signed in can open, one entry per language.
     *
     * @return array[] each ['loc' => URL, 'lastmod' => Y-m-d]
     */
    public static function sitemap_entries(): array {
        global $DB;
        $entries = [];
        $add = function(array $urls, int $time) use (&$entries) {
            foreach ($urls as $url) {
                $entries[] = ['loc' => $url, 'lastmod' => date('Y-m-d', $time)];
            }
        };

        $articles = array_filter($DB->get_records('nit_articles', ['status' => article_manager::STATUS_PUBLISHED],
            'published_at DESC, id DESC'), fn($article) => article_manager::can_view($article, 0));
        $newest = 0;
        foreach ($articles as $article) {
            // An article scheduled for later changes for the visitor on the day it comes out.
            $time = max((int) $article->timemodified, (int) $article->published_at);
            $newest = max($newest, $time);
            $add(self::article_urls($article), $time);
        }

        // The text of a page is in its blocks, which keep their own time.
        $blocks = $DB->get_records_sql_menu("SELECT subpagepattern, MAX(timemodified) FROM {block_instances}
            WHERE pagetypepattern = 'local-nit_pages-page' AND subpagepattern IS NOT NULL GROUP BY subpagepattern");
        foreach (page_manager::get_all_pages(true, true) as $page) {
            if (page_manager::can_view($page, 0)) {
                $add(self::page_urls($page), max((int) $page->timemodified, (int) ($blocks[$page->id] ?? 0),
                    $page->default_key === 'articles' ? $newest : 0));
            }
        }
        return $entries;
    }

    /**
     * When the next scheduled article comes out: a cached sitemap is out of date from then on.
     *
     * @return int 0 = none is scheduled
     */
    public static function next_publish(): int {
        global $DB;
        return (int) $DB->get_field_select('nit_articles', 'MIN(published_at)', 'status = :st AND published_at > :now',
            ['st' => article_manager::STATUS_PUBLISHED, 'now' => time()]);
    }

    /**
     * Drop the cached sitemap, so the next request builds it again.
     */
    public static function purge_sitemap(): void {
        if (\core_component::get_plugin_directory('theme', 'nit')) {
            \cache::make('theme_nit', 'frontpage')->delete('sitemap');
        }
    }

    /**
     * An absolute URL as text.
     *
     * @param string $path
     * @param array $params
     * @return string
     */
    private static function url(string $path, array $params): string {
        return (new \moodle_url($path, $params))->out(false);
    }
}
