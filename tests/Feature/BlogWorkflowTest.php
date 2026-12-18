<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BlogWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function writer()
    {
        return User::where('email', 'writer@blogsphere.test')->first();
    }

    private function admin()
    {
        return User::where('email', 'admin@blogsphere.test')->first();
    }

    private function story()
    {
        return Post::where('status', 'published')->first();
    }

    public function test_public_can_read_published_posts_and_categories(): void
    {
        $this->getJson('/api/posts')->assertOk()->assertJsonCount(6);
        $this->getJson('/api/categories')->assertOk()->assertJsonCount(6);
    }

    public function test_popular_and_related_lists_use_published_stories(): void
    {
        $post = $this->story();
        $popular = $this->getJson('/api/posts/popular')->assertOk()->json();
        $related = $this->getJson('/api/posts/'.$post->id.'/related')->assertOk()->json();
        $this->assertCount(5, $popular);
        $this->assertLessThanOrEqual(3, count($related));
        $this->assertNotContains($post->id, array_column($related, 'id'));
        $this->assertNotContains('draft', array_column($popular, 'status'));
    }

    public function test_post_listing_accepts_bounded_optional_pagination(): void
    {
        $first = $this->getJson('/api/posts?page=1&per_page=2')->assertOk()->json();
        $second = $this->getJson('/api/posts?page=2&per_page=2')->assertOk()->json();
        $this->assertCount(2, $first['data']);
        $this->assertSame(6, $first['total']);
        $this->assertNotSame($first['data'][0]['id'], $second['data'][0]['id']);
        $this->getJson('/api/posts?page=1&per_page=100')->assertUnprocessable();
        $this->getJson('/api/posts')->assertOk()->assertJsonCount(6);
    }

    public function test_register_and_login_returns_real_token(): void
    {
        $this->postJson('/api/register', ['name' => 'New Writer', 'email' => 'new@example.com', 'password' => 'password123'])->assertOk()->assertJsonStructure(['user', 'token']);
        $this->postJson('/api/login', ['email' => 'new@example.com', 'password' => 'password123'])->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/login', ['email' => 'new@example.com', 'password' => 'wrong'])->assertStatus(422);
    }

    public function test_guest_cannot_create_story(): void
    {
        $this->postJson('/api/posts', [])->assertUnauthorized();
    }

    public function test_writer_can_create_and_admin_can_publish(): void
    {
        Sanctum::actingAs($this->writer());
        $p = $this->postJson('/api/posts', ['title' => 'My story', 'excerpt' => 'A summary', 'content' => 'My first story.', 'category' => 'Lifestyle', 'status' => 'pending'])->assertOk()->assertJsonPath('status', 'pending')->json();
        $this->getJson('/api/posts')->assertJsonMissing(['title' => 'My story']);
        $this->patchJson('/api/admin/posts/'.$p['id'], ['status' => 'published'])->assertForbidden();
        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/admin/posts/'.$p['id'], ['status' => 'published'])->assertOk()->assertJsonPath('status', 'published');
        $this->getJson('/api/posts')->assertJsonFragment(['title' => 'My story']);
    }

    public function test_reaction_and_bookmark_toggle(): void
    {
        Sanctum::actingAs($this->writer());
        $id = $this->story()->id;
        $this->postJson("/api/posts/$id/reaction", ['type' => 'love'])->assertOk()->assertJsonPath('reaction', 'love')->assertJsonPath('reactions_count', 1);
        $this->postJson("/api/posts/$id/reaction", ['type' => 'love'])->assertOk()->assertJsonPath('reaction', null);
        $this->postJson("/api/posts/$id/bookmark")->assertOk()->assertJsonPath('bookmarked', true);
        $this->getJson('/api/me/bookmarks')->assertJsonCount(1);
        $this->postJson("/api/posts/$id/bookmark")->assertOk()->assertJsonPath('bookmarked', false);
    }

    public function test_comment_reply_and_view(): void
    {
        Sanctum::actingAs($this->writer());
        $p = $this->story();
        $id = $p->id;
        $r = $this->postJson("/api/posts/$id/comments", ['body' => 'Great story'])->assertOk()->assertJsonCount(1)->json();
        $this->postJson("/api/posts/$id/comments", ['body' => 'Thank you', 'parent_id' => $r[0]['id']])->assertOk()->assertJsonCount(2);
        $this->postJson("/api/posts/$id/view")->assertOk()->assertJsonPath('views', $p->views + 1);
    }

    public function test_moderation_reports_follow_and_block(): void
    {
        $u = $this->writer();
        Sanctum::actingAs($u);
        $p = $this->story();
        $this->postJson('/api/authors/'.$p->user_id)->assertOk()->assertJsonPath('following', true);
        $this->postJson('/api/posts/'.$p->id.'/report', ['reason' => 'Review this'])->assertOk();
        Sanctum::actingAs($this->admin());
        $r = $this->getJson('/api/admin/reports')->assertOk()->json();
        $this->patchJson('/api/admin/reports/'.$r[0]['id'], ['status' => 'resolved'])->assertOk()->assertJsonPath('status', 'resolved');
        $this->patchJson('/api/admin/users/'.$u->id, ['blocked' => true])->assertOk()->assertJsonPath('blocked', true);
        $this->postJson('/api/login', ['email' => $u->email, 'password' => 'password'])->assertForbidden();
    }

    public function test_only_author_or_admin_can_modify_story(): void
    {
        Sanctum::actingAs($this->writer());
        $p = $this->story();
        $this->deleteJson('/api/posts/'.$p->id)->assertForbidden();
    }

    public function test_image_upload_and_profile_update(): void
    {
        Sanctum::actingAs($this->writer());
        Storage::fake('public');
        $file = UploadedFile::fake()->createWithContent('cover.jpg', file_get_contents(base_path('../frontend/public/images/coffee.jpg')));
        $r = $this->post('/api/posts', ['title' => 'Image test', 'excerpt' => 'An uploaded cover', 'content' => 'Words for story', 'category' => 'Lifestyle', 'status' => 'draft', 'cover' => $file], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertStringStartsWith('/storage/covers/', $r['image']);
        Storage::disk('public')->assertExists(substr($r['image'], 9));
        $this->putJson('/api/me',['name' => 'New Name', 'bio' => 'Writer bio'])->assertOk()->assertJsonPath('name','New Name');
    }

    public function test_rich_text_is_sanitized_and_legacy_markdown_stays_intact(): void
    {
        Sanctum::actingAs($this->writer());
        $legacy = $this->postJson('/api/posts', ['title' => 'Legacy', 'excerpt' => 'Old format', 'content' => '**Bold**', 'category' => 'Lifestyle', 'status' => 'draft'])->assertOk()->json();
        $this->assertSame('**Bold**', $legacy['content']);
        $this->assertSame('markdown', $legacy['content_format']);
        $new = $this->postJson('/api/posts', ['title' => 'Rich story', 'excerpt' => 'Formatted', 'content' => '<h2>Safe</h2><script>alert(1)</script><p onclick="evil()">Text <a href="javascript:evil()">link</a></p>', 'content_format' => 'html', 'category' => 'Lifestyle', 'status' => 'draft', 'tags' => ['Design'], 'seo_title' => 'A rich story'])->assertOk()->json();
        $this->assertStringContainsString('<h2>Safe</h2>', $new['content']);
        $this->assertStringNotContainsString('script', $new['content']);
        $this->assertStringNotContainsString('onclick', $new['content']);
        $this->assertStringNotContainsString('javascript:', $new['content']);
        $this->assertSame(['Design'], $new['tags']);
        $this->assertStringContainsString('youtube.com/embed/', \App\Support\RichText::clean('<iframe src="https://www.youtube.com/embed/abc123" allowfullscreen></iframe>'));
        $this->assertStringNotContainsString('evil.example', \App\Support\RichText::clean('<iframe src="https://evil.example/embed/abc123"></iframe>'));
    }

    public function test_editing_html_keeps_its_format_and_slug_when_omitted(): void
    {
        Sanctum::actingAs($this->writer());
        $created = $this->postJson('/api/posts', ['title' => 'Original story', 'excerpt' => 'Summary', 'content' => '<p>Safe</p>', 'content_format' => 'html', 'category' => 'Lifestyle', 'status' => 'draft'])->assertOk()->json();
        $updated = $this->putJson('/api/posts/'.$created['id'], ['title' => 'Renamed story', 'excerpt' => 'Summary', 'content' => '<p>Safe</p><script>alert(1)</script>', 'category' => 'Lifestyle', 'status' => 'draft'])->assertOk()->json();
        $this->assertSame('html', $updated['content_format']);
        $this->assertSame($created['slug'], $updated['slug']);
        $this->assertStringNotContainsString('script', $updated['content']);
    }

    public function test_slug_lookup_preserves_existing_numeric_post_urls(): void
    {
        $post = $this->story();
        $post->update(['slug' => 'read-this-story']);
        $this->getJson('/api/posts/'.$post->id)->assertOk()->assertJsonPath('id', $post->id);
        $this->getJson('/api/posts/by-slug/read-this-story')->assertOk()->assertJsonPath('id', $post->id);
        $this->getJson('/api/posts/by-slug/missing-story')->assertNotFound();
    }

    public function test_rich_image_caption_and_size_are_sanitized(): void
    {
        $html = \App\Support\RichText::clean('<figure><img src="/storage/editor/photo.png" alt="A tree" width="640" onerror="evil()"><figcaption>Morning light</figcaption></figure><img src="/storage/editor/huge.png" width="90000">');
        $this->assertStringContainsString('<figcaption>Morning light</figcaption>', $html);
        $this->assertStringContainsString('width="640"', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('90000', $html);
    }

    public function test_editor_image_requires_login_and_valid_image(): void
    {
        $this->postJson('/api/uploads/editor')->assertUnauthorized();
        Sanctum::actingAs($this->writer());
        Storage::fake('public');
        $this->postJson('/api/uploads/editor', ['image' => UploadedFile::fake()->create('bad.txt')])->assertUnprocessable();
        $file = UploadedFile::fake()->image('inline.png');
        $url = $this->post('/api/uploads/editor', ['image' => $file], ['Accept' => 'application/json'])->assertOk()->json('url');
        Storage::disk('public')->assertExists(substr($url, 9));
    }

    public function test_scheduled_post_publishes_when_due(): void
    {
        Sanctum::actingAs($this->writer());
        $post = $this->postJson('/api/posts', ['title' => 'Later', 'excerpt' => 'Scheduled', 'content' => '<p>Later story</p>', 'content_format' => 'html', 'category' => 'Lifestyle', 'status' => 'scheduled', 'scheduled_at' => now()->addMinute()->toIso8601String()])->assertOk()->assertJsonPath('status', 'pending')->json();
        $this->getJson('/api/posts')->assertJsonMissing(['title' => 'Later']);
        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/admin/posts/'.$post['id'], ['status' => 'published'])->assertOk()->assertJsonPath('status', 'scheduled');
        $this->travel(2)->minutes();
        $this->artisan('schedule:run')->assertExitCode(0);
        $this->assertSame('published', Post::find($post['id'])->status);
    }

    public function test_profile_images_and_links_are_validated(): void
    {
        Sanctum::actingAs($this->writer());
        Storage::fake('public');
        $this->putJson('/api/me', ['name' => 'Writer', 'website' => 'javascript:alert(1)'])->assertUnprocessable();
        $response = $this->post('/api/me', ['_method' => 'PUT', 'name' => 'Writer', 'bio' => 'Writing stories', 'website' => 'https://example.com', 'avatar_file' => UploadedFile::fake()->image('avatar.png')], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertSame('https://example.com', $response['website']);
        Storage::disk('public')->assertExists(substr($response['avatar'], 9));
    }

    public function test_collections_and_reading_history_are_private(): void
    {
        $post = $this->story();
        $this->getJson('/api/me/collections')->assertUnauthorized();
        Sanctum::actingAs($this->writer());
        $collection = $this->postJson('/api/me/collections', ['name' => 'Favorites'])->assertOk()->json();
        $this->postJson('/api/me/collections/'.$collection['id'].'/posts/'.$post->id)->assertOk()->assertJsonPath('saved', true);
        $this->getJson('/api/me/collections')->assertOk()->assertJsonPath('0.posts.0.id', $post->id);
        $this->postJson('/api/posts/'.$post->id.'/view')->assertOk();
        $firstSeen = \Illuminate\Support\Facades\DB::table('reading_history')->where('user_id', $this->writer()->id)->where('post_id', $post->id)->value('created_at');
        $this->travel(1)->minutes();
        $this->postJson('/api/posts/'.$post->id.'/view')->assertOk();
        $this->assertSame($firstSeen, \Illuminate\Support\Facades\DB::table('reading_history')->where('user_id', $this->writer()->id)->where('post_id', $post->id)->value('created_at'));
        $this->getJson('/api/me/history')->assertOk()->assertJsonPath('0.is_read', false);
        $this->patchJson('/api/me/history/'.$post->id)->assertOk();
        $this->patchJson('/api/me/history/'.$post->id)->assertOk();
        $this->getJson('/api/me/history')->assertJsonPath('0.is_read', true);
        $this->deleteJson('/api/me/history/'.$post->id)->assertOk();
        $this->getJson('/api/me/history')->assertJsonCount(0);
        Sanctum::actingAs($this->admin());
        $this->deleteJson('/api/me/collections/'.$collection['id'])->assertNotFound();
    }

    public function test_author_profile_counts_and_follower_lists(): void
    {
        $writer = $this->writer();
        $admin = $this->admin();
        Sanctum::actingAs($writer);
        $this->postJson('/api/authors/'.$admin->id)->assertOk();
        $this->getJson('/api/authors/'.$admin->id)->assertOk()->assertJsonPath('followers_count', 1);
        $this->getJson('/api/authors/'.$admin->id.'/followers')->assertOk()->assertJsonPath('0.id', $writer->id);
        $this->getJson('/api/authors/'.$writer->id.'/following')->assertOk()->assertJsonPath('0.id', $admin->id);
    }

    public function test_only_admin_can_manage_tags_and_site_settings(): void
    {
        Sanctum::actingAs($this->writer());
        $this->postJson('/api/admin/tags', ['name' => 'Editorial'])->assertForbidden();
        $this->putJson('/api/admin/settings', ['name' => 'Other'])->assertForbidden();
        Sanctum::actingAs($this->admin());
        $this->postJson('/api/admin/tags', ['name' => 'Editorial'])->assertOk()->assertJsonFragment(['Editorial']);
        $this->getJson('/api/tags')->assertOk()->assertJsonFragment(['Editorial']);
        $this->putJson('/api/admin/settings', ['name' => 'BlogSphere Journal', 'description' => 'Thoughtful stories'])->assertOk()->assertJsonPath('name', 'BlogSphere Journal');
        $this->getJson('/api/site-settings')->assertJsonPath('description', 'Thoughtful stories');
        $this->deleteJson('/api/admin/tags/Editorial')->assertOk();
    }

    public function test_admin_activity_records_actor_and_action(): void
    {
        Sanctum::actingAs($this->admin());
        $this->postJson('/api/admin/tags', ['name' => 'Audit topic'])->assertOk();
        $this->getJson('/api/admin/activity')->assertOk()
            ->assertJsonPath('0.user_name', $this->admin()->name)
            ->assertJsonPath('0.action', 'Created tag')
            ->assertJsonPath('0.details', 'Audit topic');
    }

    public function test_admin_audit_keeps_moderation_and_user_changes(): void
    {
        Sanctum::actingAs($this->admin());
        $post = $this->story();
        $writer = $this->writer();
        $this->patchJson('/api/admin/posts/'.$post->id, ['featured' => true])->assertOk();
        $this->patchJson('/api/admin/users/'.$writer->id, ['blocked' => true])->assertOk();
        $actions = array_column($this->getJson('/api/admin/activity')->assertOk()->json(), 'action');
        $this->assertContains('Moderated story', $actions);
        $this->assertContains('Blocked user', $actions);
    }

    public function test_admin_story_list_supports_server_pagination(): void
    {
        Sanctum::actingAs($this->admin());
        $response = $this->getJson('/api/admin/posts?page=1&per_page=3')->assertOk()->json();
        $this->assertCount(3, $response['data']);
        $this->assertSame(Post::count(), $response['total']);
    }
}
