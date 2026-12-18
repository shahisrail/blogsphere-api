<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Models\User;
use App\Models\Post;
use App\Models\Comment;
use App\Models\Report;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SwaggerContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_swagger_document_matches_every_api_route(): void
    {
        $spec = json_decode(file_get_contents(public_path('docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('3.0.3', $spec['openapi']);
        $documented = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) $documented[] = strtoupper($method).' /api'.$path;
        }
        $actual = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) continue;
            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') continue;
                $actual[] = $method.' /'.$route->uri();
            }
        }
        sort($documented);
        sort($actual);
        $this->assertSame($actual, $documented);
    }

    public function test_swagger_assets_are_present(): void
    {
        foreach (['index.html', 'openapi.json', 'swagger-ui.css', 'swagger-ui-bundle.js', 'swagger-ui-standalone-preset.js'] as $file) {
            $this->assertFileExists(public_path('docs/'.$file));
        }
    }

    public function test_swagger_multipart_routes_work_and_admin_categories_are_private(): void
    {
        $this->getJson('/api/admin/categories')->assertUnauthorized();
        $writer = User::where('email', 'writer@blogsphere.test')->firstOrFail();
        Sanctum::actingAs($writer);
        $this->getJson('/api/admin/categories')->assertForbidden();
        Storage::fake('public');
        $profile = $this->post('/api/me', ['name' => 'Writer Updated', 'avatar_file' => UploadedFile::fake()->image('face.png')], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertStringStartsWith('/storage/avatars/', $profile['avatar']);
        $post = Post::where('user_id', $writer->id)->firstOrFail();
        $this->post('/api/posts/'.$post->id, ['title' => 'Updated with Swagger', 'excerpt' => 'Swagger multipart', 'content' => 'Updated article', 'category' => 'Lifestyle', 'status' => 'draft', 'cover' => UploadedFile::fake()->image('cover.png')], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('title', 'Updated with Swagger');
    }

    public function test_every_documented_get_endpoint_returns_json(): void
    {
        $spec = json_decode(file_get_contents(public_path('docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $post = Post::where('status', 'published')->firstOrFail();
        $post->update(['slug' => 'swagger-test-story']);
        $writer = User::where('email', 'writer@blogsphere.test')->firstOrFail();
        $admin = User::where('email', 'admin@blogsphere.test')->firstOrFail();
        foreach ($spec['paths'] as $path => $operations) {
            if (! isset($operations['get'])) continue;
            $url = str_replace(['{post}', '{user}', '{slug}'], [(string) $post->id, (string) $writer->id, 'swagger-test-story'], '/api'.$path);
            $security = $operations['get']['security'] ?? [];
            if (str_starts_with($path, '/admin/')) Sanctum::actingAs($admin);
            elseif ($security === [['bearerAuth' => []]]) Sanctum::actingAs($writer);
            $response = $this->getJson($url)->assertOk();
            $this->assertIsArray($response->json(), $url);
        }
    }

    public function test_documented_protected_endpoints_reject_guests(): void
    {
        $spec = json_decode(file_get_contents(public_path('docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $post = Post::where('status', 'published')->firstOrFail();
        $writer = User::where('email', 'writer@blogsphere.test')->firstOrFail();
        $comment = Comment::create(['post_id' => $post->id, 'user_id' => $writer->id, 'body' => 'Test comment']);
        $report = Report::create(['post_id' => $post->id, 'user_id' => $writer->id, 'reason' => 'Test report']);
        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if (($operation['security'] ?? null) !== [['bearerAuth' => []]]) continue;
                $url = str_replace(['{post}', '{user}', '{comment}', '{report}', '{collection}', '{name}', '{tag}'], [(string) $post->id, (string) $writer->id, (string) $comment->id, (string) $report->id, '1', 'Lifestyle', 'Editorial'], '/api'.$path);
                $this->json(strtoupper($method), $url, [])->assertUnauthorized();
            }
        }
    }

    public function test_documented_admin_endpoints_reject_writers(): void
    {
        $spec = json_decode(file_get_contents(public_path('docs/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $post = Post::where('status', 'published')->firstOrFail();
        $writer = User::where('email', 'writer@blogsphere.test')->firstOrFail();
        $comment = Comment::create(['post_id' => $post->id, 'user_id' => $writer->id, 'body' => 'Test comment']);
        $report = Report::create(['post_id' => $post->id, 'user_id' => $writer->id, 'reason' => 'Test report']);
        Sanctum::actingAs($writer);
        foreach ($spec['paths'] as $path => $operations) {
            if (! str_starts_with($path, '/admin/')) continue;
            foreach ($operations as $method => $operation) {
                $url = str_replace(['{post}', '{user}', '{comment}', '{report}', '{name}', '{tag}'], [(string) $post->id, (string) $writer->id, (string) $comment->id, (string) $report->id, 'Lifestyle', 'Editorial'], '/api'.$path);
                $this->json(strtoupper($method), $url, [])->assertForbidden();
            }
        }
    }
}
