<?php
declare(strict_types=1);

namespace App\Controllers\Storefront;

use App\Core\{Request, View};
use App\Data\MockData;
use App\Services\StorefrontContext;

final class NewsController
{
    public function index(): void
    {
        $posts = MockData::publishedPosts();
        $featured = array_shift($posts);
        $this->render('news_list', 'Tin công nghệ', compact('featured', 'posts'));
    }

    public function detail(): void
    {
        $posts = array_column(MockData::publishedPosts(), null, 'slug');
        $slug = Request::get('slug');
        $post = is_string($slug) ? ($posts[$slug] ?? null) : null;
        if (!$post) {
            http_response_code(404);
            $this->render('news_detail', 'Không tìm thấy bài viết', ['post' => null]);
            return;
        }
        unset($posts[$slug]);
        $paragraphs = preg_split('~</p\s*>~i', $post['content'], -1, PREG_SPLIT_NO_EMPTY);
        $paragraphs = array_filter(array_map(static fn ($p) => trim(html_entity_decode(strip_tags($p), ENT_QUOTES | ENT_HTML5, 'UTF-8')), $paragraphs));
        $this->render('news_detail', $post['title'], [
            'post' => $post, 'paragraphs' => $paragraphs, 'related' => array_slice($posts, 0, 3),
            'author' => array_column(MockData::rows('users'), 'full_name', 'id')[$post['author_id']] ?? '',
        ]);
    }

    private function render(string $view, string $title, array $data): void
    {
        View::render('storefront/' . $view, $data + ['pageTitle' => $title . ' — nhfnpC',
            'pageStyles' => ['css/storefront-support.css']] + StorefrontContext::data());
    }
}
