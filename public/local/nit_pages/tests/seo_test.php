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
 * What search engines are told: only what a visitor can open, one URL per language.
 *
 * @package    local_nit_pages
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_nit_pages\seo
 * @covers     \local_nit_pages\page_manager
 */
final class seo_test extends \advanced_testcase {

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * A page.
     *
     * @param string $slug
     * @param array $data
     * @return \stdClass
     */
    private function page(string $slug, array $data = []): \stdClass {
        return page_manager::save_page($data + ['title_ar' => 'صفحة', 'title_en' => $slug, 'slug_ar' => 'ص-' . $slug,
            'slug_en' => $slug]);
    }

    /**
     * An article.
     *
     * @param string $slug
     * @param array $data
     * @return \stdClass
     */
    private function article(string $slug, array $data = []): \stdClass {
        return article_manager::save_article($data + ['title_ar' => 'مقال', 'title_en' => $slug, 'slug' => $slug,
            'body_en' => '<p>Text</p>', 'status' => article_manager::STATUS_PUBLISHED]);
    }

    public function test_sitemap_lists_only_what_a_visitor_can_open(): void {
        $this->setAdminUser(); // The admin sees drafts; the sitemap must not.
        $this->page('open-page');
        $this->page('draft-page', ['status' => page_manager::STATUS_DRAFT]);
        $this->page('members-page', ['loggedin_only' => 1]);
        $this->article('open-article');
        $this->article('draft-article', ['status' => article_manager::STATUS_DRAFT]);
        $this->article('future-article', ['published_at' => time() + DAYSECS]);

        $text = implode("\n", array_column(seo::sitemap_entries(), 'loc'));
        $this->assertStringContainsString('page.php?p=open-page&lang=en', $text);
        $this->assertStringContainsString('article.php?a=open-article&lang=en', $text);
        foreach (['draft-page', 'members-page', 'draft-article', 'future-article'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $text);
        }
    }

    public function test_publishing_drops_the_cached_sitemap(): void {
        $cache = \cache::make('theme_nit', 'frontpage');
        $draft = $this->article('later', ['status' => article_manager::STATUS_DRAFT]);
        $cache->set('sitemap', ['expires' => time() + 3600, 'xml' => 'old']);
        article_manager::toggle_status((int) $draft->id);
        $this->assertFalse($cache->get('sitemap'));

        $cache->set('sitemap', ['expires' => time() + 3600, 'xml' => 'old']);
        $this->page('new-page');
        $this->assertFalse($cache->get('sitemap'));

        // A scheduled article ends the cache when it comes out.
        $this->assertSame(0, seo::next_publish());
        $when = time() + 600;
        $this->article('scheduled', ['published_at' => $when]);
        $this->assertSame($when, seo::next_publish());
    }

    public function test_lastmod_follows_the_text_of_a_page(): void {
        global $DB;
        $page = $this->page('dated');
        $DB->set_field('nit_pages', 'timemodified', make_timestamp(2026, 1, 1), ['id' => $page->id]);
        page_manager::set_source_html((int) $page->id, '<p>New text</p>');
        $dates = array_column(seo::sitemap_entries(), 'lastmod', 'loc');
        $this->assertSame(date('Y-m-d'), $dates[seo::page_urls($page)['en']]);
    }

    public function test_hreflang_only_for_languages_the_text_exists_in(): void {
        $both = $this->article('both', ['body_ar' => '<p>نص</p>']);
        $urls = seo::article_urls($both, ['ar', 'en']);
        $this->assertSame(['ar', 'en'], array_keys($urls));
        $html = seo::head_links($urls, 'ar');
        $this->assertStringContainsString('rel="canonical" href="' . s($urls['ar']) . '"', $html);
        foreach (['ar', 'en', 'x-default'] as $code) {
            $this->assertStringContainsString('hreflang="' . $code . '"', $html);
        }

        // English only: no alternates, and the Arabic site shows and points to the English text.
        $english = $this->article('english');
        $urls = seo::article_urls($english, ['ar', 'en']);
        $this->assertSame(['en'], array_keys($urls));
        $this->assertSame('en', seo::article_language($english, 'ar'));
        $this->assertStringNotContainsString('hreflang', seo::head_links($urls, 'en'));

        // Each language of a page has its own slug.
        $urls = seo::page_urls($this->page('about-us'), ['ar', 'en']);
        $this->assertStringContainsString('p=' . rawurlencode('ص-about-us') . '&lang=ar', $urls['ar']);
        $this->assertStringContainsString('p=about-us&lang=en', $urls['en']);
    }

    public function test_source_html_is_replaced_not_added(): void {
        $page = $this->page('text');
        $this->assertSame('', page_manager::get_source_html((int) $page->id));
        page_manager::set_source_html((int) $page->id, '<p>One</p>');
        page_manager::set_source_html((int) $page->id, '<p>Two</p>');
        $this->assertSame('<p>Two</p>', page_manager::get_source_html((int) $page->id));
        $this->assertStringNotContainsString('One', page_manager::get_page_html($page));
    }
}
