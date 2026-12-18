<?php

namespace App\Http\Controllers;

use App\Models\Bookmark;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\Report;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BlogController extends Controller
{
    private function viewer(Request $r)
    {
        return $r->user('sanctum');
    }

    private function member(Request $r)
    {
        $u = $this->viewer($r);
        abort_unless($u, 401, 'Please sign in first.');
        abort_if($u->blocked, 403, 'Account blocked.');

        return $u;
    }

    private function administrator(Request $r)
    {
        $u = $this->member($r);
        abort_unless($u->role === 'admin', 403);

        return $u;
    }

    private function owner(Request $r, Post $p)
    {
        $u = $this->member($r);
        abort_unless($u->id === $p->user_id || $u->role === 'admin', 403);

        return $u;
    }

    private function visible(Request $r, Post $p)
    {
        $u = $this->viewer($r);
        abort_unless($p->status === 'published' || ($u && ($u->id === $p->user_id || $u->role === 'admin')), 404);
    }

    private function publicUser(User $u)
    {
        return $u->only(['id', 'name', 'bio', 'role', 'avatar', 'cover_photo', 'website', 'social_url']);
    }

    private function payload(Post $p, Request $r)
    {
        $p->loadMissing('user');
        $p->loadCount(['reactions', 'comments', 'bookmarks']);
        $u = $this->viewer($r);

        return array_merge($p->toArray(), ['user' => $this->publicUser($p->user), 'bookmarked' => $u ? Bookmark::where('post_id', $p->id)->where('user_id', $u->id)->exists() : false, 'reaction' => $u ? Reaction::where('post_id', $p->id)->where('user_id', $u->id)->value('type') : null]);
    }

    private function listing($query, Request $r)
    {
        if ($r->filled('page')) {
            $options = $r->validate(['page' => 'integer|min:1', 'per_page' => 'sometimes|integer|min:1|max:50']);
            return $query->latest()->paginate($options['per_page'] ?? 12)->through(fn ($p) => $this->payload($p, $r));
        }
        return $query->latest()->get()->map(fn ($p) => $this->payload($p, $r));
    }

    private function activity($uid, $message)
    {
        DB::table('activity')->insert(['user_id' => $uid, 'message' => $message, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function audit(User $actor, string $action, ?string $details = null): void
    {
        DB::table('admin_audit_logs')->insert(['actor_id' => $actor->id, 'action' => $action, 'details' => $details, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function register(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:255|unique:users', 'password' => 'required|string|min:8|max:128']);
        $u = User::create($d)->fresh();

        return ['user' => $u, 'token' => $u->createToken('blogsphere')->plainTextToken];
    }

    public function login(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        $u = User::where('email', $d['email'])->first();
        abort_unless($u && Hash::check($d['password'], $u->password), 422, 'Invalid credentials.');
        abort_if($u->blocked, 403, 'Account blocked.');

        return ['user' => $u, 'token' => $u->createToken('blogsphere')->plainTextToken];
    }

    public function logout(Request $r)
    {
        $this->member($r)->currentAccessToken()->delete();

        return ['ok' => true];
    }

    public function categories()
    {
        return DB::table('categories')->orderBy('name')->pluck('name');
    }

    public function adminCategories(Request $r)
    {
        $this->administrator($r);
        return $this->categories();
    }

    public function tags()
    {
        return DB::table('tags')->orderBy('name')->pluck('name');
    }

    public function siteSettings()
    {
        return array_merge(['name' => 'BlogSphere', 'description' => 'Stories worth sharing.', 'logo' => null, 'favicon' => null], DB::table('site_settings')->pluck('value', 'key')->all());
    }

    public function updateSiteSettings(Request $r)
    {
        $actor = $this->administrator($r);
        $d = $r->validate(['name' => 'required|string|max:100', 'description' => 'nullable|string|max:300', 'logo_file' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:2048', 'favicon_file' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:1024']);
        foreach (['logo_file' => 'logo', 'favicon_file' => 'favicon'] as $input => $key) {
            if ($r->hasFile($input)) $d[$key] = '/storage/'.$r->file($input)->store('branding', 'public');
            unset($d[$input]);
        }
        foreach ($d as $key => $value) DB::table('site_settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        $this->audit($actor, 'Updated website settings');
        return $this->siteSettings();
    }

    public function addTag(Request $r)
    {
        $actor = $this->administrator($r);
        $d = $r->validate(['name' => 'required|string|max:30|unique:tags,name']);
        DB::table('tags')->insert(['name' => $d['name'], 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($actor, 'Created tag', $d['name']);
        return $this->tags();
    }

    public function deleteTag(Request $r, string $tag)
    {
        $actor = $this->administrator($r);
        abort_unless(DB::table('tags')->where('name', $tag)->delete(), 404);
        $this->audit($actor, 'Deleted tag', $tag);
        return $this->tags();
    }

    public function adminActivity(Request $r)
    {
        $this->administrator($r);
        return DB::table('admin_audit_logs')->leftJoin('users', 'admin_audit_logs.actor_id', '=', 'users.id')
            ->select('admin_audit_logs.id', 'admin_audit_logs.action', 'admin_audit_logs.details', 'admin_audit_logs.created_at', 'users.name as user_name')
            ->latest('admin_audit_logs.id')->get();
    }

    public function index(Request $r)
    {
        return $this->listing(Post::where('status', 'published'), $r);
    }

    public function popular(Request $r)
    {
        return Post::where('status', 'published')->withCount(['reactions', 'comments'])
            ->get()->sortByDesc(fn ($p) => $p->views + $p->reactions_count * 5 + $p->comments_count * 8)
            ->take(5)->values()->map(fn ($p) => $this->payload($p, $r));
    }

    public function related(Request $r, Post $post)
    {
        $this->visible($r, $post);
        $tags = $post->tags ?? [];
        return Post::where('status', 'published')->whereKeyNot($post->id)->get()
            ->sortByDesc(fn ($candidate) => (int) ($candidate->category === $post->category) * 3 + count(array_intersect($tags, $candidate->tags ?? [])))
            ->take(3)->values()->map(fn ($p) => $this->payload($p, $r));
    }

    public function show(Request $r, Post $post)
    {
        $this->visible($r, $post);

        return $this->payload($post->refresh(), $r);
    }

    public function showBySlug(Request $r, string $slug)
    {
        $post = Post::where('slug', $slug)->firstOrFail();
        $this->visible($r, $post);
        return $this->payload($post, $r);
    }

    public function view(Request $r, Post $post)
    {
        abort_unless($post->status === 'published', 404);
        $post->increment('views');
        if ($u = $this->viewer($r)) DB::table('reading_history')->upsert([['user_id' => $u->id, 'post_id' => $post->id, 'created_at' => now(), 'updated_at' => now()]], ['user_id', 'post_id'], ['updated_at']);

        return $this->payload($post, $r);
    }

    private function postData(Request $r, ?Post $existing = null)
    {
        $d = $r->validate(['title' => 'required|string|max:180', 'excerpt' => 'required|string|max:300', 'content' => 'required|string|max:100000', 'content_format' => 'sometimes|in:markdown,html', 'category' => 'required|exists:categories,name', 'status' => 'required|in:draft,pending,scheduled', 'slug' => ['nullable', 'alpha_dash', 'max:190', Rule::unique('posts')->ignore($r->route('post')?->id)], 'seo_title' => 'nullable|string|max:180', 'meta_description' => 'nullable|string|max:300', 'tags' => 'nullable|array|max:10', 'tags.*' => 'string|max:30', 'scheduled_at' => 'nullable|date|after:now', 'cover' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120', 'remove_cover' => 'sometimes|boolean']);
        if (($d['status'] ?? '') === 'scheduled' && empty($d['scheduled_at'])) throw \Illuminate\Validation\ValidationException::withMessages(['scheduled_at' => 'Choose a future publishing date.']);
        unset($d['cover']);
        if ($d['remove_cover'] ?? false) $d['image'] = '/images/desk.jpg';
        unset($d['remove_cover']);
        $d['content_format'] = $d['content_format'] ?? $existing?->content_format ?? 'markdown';
        if ($d['content_format'] === 'html') $d['content'] = RichText::clean($d['content']);
        $d['slug'] = ($d['slug'] ?? null) ?: ($existing?->slug ?: Str::slug($d['title']).'-'.Str::lower(Str::random(6)));
        if ($r->hasFile('cover')) {
            $d['image'] = '/storage/'.$r->file('cover')->store('covers', 'public');
        }$d['reading_time'] = max(1, (int) ceil(str_word_count(strip_tags($d['content'])) / 200));

        return $d;
    }

    public function store(Request $r)
    {
        $u = $this->member($r);
        $d = $this->postData($r);
        if ($d['status'] === 'scheduled' && $u->role !== 'admin') $d['status'] = 'pending';
        $post = Post::create($d + ['user_id' => $u->id, 'image' => '/images/desk.jpg']);

        return $this->payload($post->refresh(), $r);
    }

    public function editorImage(Request $r)
    {
        $this->member($r);
        $r->validate(['image' => 'required|image|mimes:jpeg,jpg,png,webp|max:5120']);
        return ['url' => '/storage/'.$r->file('image')->store('editor', 'public')];
    }

    public function update(Request $r, Post $post)
    {
        $u = $this->owner($r, $post);
        $d = $this->postData($r, $post);
        if ($d['status'] === 'scheduled' && $u->role !== 'admin') $d['status'] = 'pending';
        $post->update($d);

        return $this->payload($post, $r);
    }

    public function destroy(Request $r, Post $post)
    {
        $this->owner($r, $post);
        $post->delete();

        return ['ok' => true];
    }

    public function mine(Request $r)
    {
        $u = $this->member($r);

        return $this->listing(Post::where('user_id', $u->id), $r);
    }

    public function bookmarks(Request $r)
    {
        $u = $this->member($r);

        return $this->listing(Post::where('status', 'published')->whereHas('bookmarks', fn ($q) => $q->where('user_id', $u->id)), $r);
    }

    public function collections(Request $r)
    {
        $u = $this->member($r);
        return DB::table('bookmark_collections')->where('user_id', $u->id)->orderBy('name')->get()->map(function ($collection) use ($r) {
            $collection->posts = $this->listing(Post::where('status', 'published')->whereIn('id', DB::table('collection_posts')->where('bookmark_collection_id', $collection->id)->pluck('post_id')), $r);
            return $collection;
        });
    }

    public function createCollection(Request $r)
    {
        $u = $this->member($r);
        $d = $r->validate(['name' => ['required', 'string', 'max:80', Rule::unique('bookmark_collections')->where('user_id', $u->id)]]);
        $id = DB::table('bookmark_collections')->insertGetId(['user_id' => $u->id, 'name' => $d['name'], 'created_at' => now(), 'updated_at' => now()]);
        return ['id' => $id, 'name' => $d['name']];
    }

    public function deleteCollection(Request $r, int $collection)
    {
        $u = $this->member($r);
        abort_unless(DB::table('bookmark_collections')->where('id', $collection)->where('user_id', $u->id)->delete(), 404);
        return ['ok' => true];
    }

    public function collectionPost(Request $r, int $collection, Post $post)
    {
        $u = $this->member($r);
        abort_unless(DB::table('bookmark_collections')->where('id', $collection)->where('user_id', $u->id)->exists(), 404);
        abort_unless($post->status === 'published', 404);
        $query = DB::table('collection_posts')->where('bookmark_collection_id', $collection)->where('post_id', $post->id);
        $saved = ! $query->exists();
        if ($saved) DB::table('collection_posts')->insert(['bookmark_collection_id' => $collection, 'post_id' => $post->id]);
        else $query->delete();
        return ['saved' => $saved];
    }

    public function history(Request $r)
    {
        $u = $this->member($r);
        return DB::table('reading_history')->where('user_id', $u->id)->latest('updated_at')->get()->map(fn ($row) => ['post' => $this->payload(Post::findOrFail($row->post_id), $r), 'is_read' => (bool) $row->is_read, 'viewed_at' => $row->updated_at]);
    }

    public function markRead(Request $r, Post $post)
    {
        $u = $this->member($r);
        $entry = DB::table('reading_history')->where('user_id', $u->id)->where('post_id', $post->id);
        abort_unless($entry->exists(), 404);
        $entry->update(['is_read' => true]);
        return ['ok' => true];
    }

    public function removeHistory(Request $r, Post $post)
    {
        $u = $this->member($r);
        DB::table('reading_history')->where('user_id', $u->id)->where('post_id', $post->id)->delete();
        return ['ok' => true];
    }

    public function bookmark(Request $r, Post $post)
    {
        $u = $this->member($r);
        abort_unless($post->status === 'published', 404);
        $b = Bookmark::where('user_id', $u->id)->where('post_id', $post->id)->first();
        if ($b) {
            $b->delete();
        } else {
            Bookmark::create(['user_id' => $u->id, 'post_id' => $post->id]);
        }

return $this->payload($post, $r);
    }

    public function reaction(Request $r, Post $post)
    {
        $u = $this->member($r);
        abort_unless($post->status === 'published', 404);
        $d = $r->validate(['type' => 'required|in:like,love,insightful']);
        $existing = Reaction::where('user_id', $u->id)->where('post_id', $post->id)->first();
        if ($existing && $existing->type === $d['type']) {
            $existing->delete();
        } else {
            Reaction::updateOrCreate(['user_id' => $u->id, 'post_id' => $post->id], $d);
            if ($post->user_id !== $u->id) {
                $this->activity($post->user_id, $u->name.' reacted to your story.');
            }
        }

return $this->payload($post, $r);
    }

    public function comments(Request $r, Post $post)
    {
        $this->visible($r, $post);

        return Comment::where('post_id', $post->id)->oldest()->get()->map(fn ($c) => array_merge($c->toArray(), ['user' => $this->publicUser($c->user)]));
    }

    public function comment(Request $r, Post $post)
    {
        $u = $this->member($r);
        abort_unless($post->status === 'published', 404);
        $d = $r->validate(['body' => 'required|string|max:2000', 'parent_id' => ['nullable', 'integer', Rule::exists('comments', 'id')->where(fn ($q) => $q->where('post_id', $post->id)->whereNull('parent_id'))]]);
        $c = Comment::create($d + ['post_id' => $post->id, 'user_id' => $u->id]);
        if ($u->id !== $post->user_id) {
            $this->activity($post->user_id, $u->name.' commented on your story.');
        }if ($c->parent_id) {
            $parent = Comment::find($c->parent_id);
            if ($parent && $parent->user_id !== $u->id && $parent->user_id !== $post->user_id) {
                $this->activity($parent->user_id, $u->name.' replied to your comment.');
            }
        }

return $this->comments($r, $post);
    }

    public function report(Request $r, Post $post)
    {
        $u = $this->member($r);
        abort_unless($post->status === 'published', 404);
        $d = $r->validate(['reason' => 'required|string|max:1000']);
        Report::create($d + ['post_id' => $post->id, 'user_id' => $u->id]);

        return ['ok' => true];
    }

    public function profile(Request $r)
    {
        $u = $this->member($r);
        $d = $r->validate(['name' => 'required|string|max:100', 'bio' => 'nullable|string|max:1000', 'website' => 'nullable|url|max:255', 'social_url' => 'nullable|url|max:255', 'avatar_file' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:2048', 'cover_file' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120']);
        unset($d['avatar_file'], $d['cover_file']);
        if ($r->hasFile('avatar_file')) $d['avatar'] = '/storage/'.$r->file('avatar_file')->store('avatars', 'public');
        if ($r->hasFile('cover_file')) $d['cover_photo'] = '/storage/'.$r->file('cover_file')->store('profile-covers', 'public');
        $u->update($d);

        return $u;
    }

    public function notifications(Request $r)
    {
        $u = $this->member($r);

        return DB::table('activity')->where('user_id', $u->id)->latest()->get();
    }

    public function author(Request $r, User $user)
    {
        $u = $this->viewer($r);

        return ['user' => $this->publicUser($user), 'posts' => $this->listing(Post::where('user_id', $user->id)->where('status', 'published'), $r), 'following' => $u ? DB::table('followers')->where('user_id', $u->id)->where('author_id', $user->id)->exists() : false, 'followers_count' => DB::table('followers')->where('author_id', $user->id)->count(), 'following_count' => DB::table('followers')->where('user_id', $user->id)->count(), 'reactions_count' => Reaction::whereIn('post_id', Post::where('user_id', $user->id)->where('status', 'published')->select('id'))->count()];
    }

    public function follow(Request $r, User $user)
    {
        $u = $this->member($r);
        abort_if($u->id === $user->id, 422);
        $q = DB::table('followers')->where('user_id', $u->id)->where('author_id', $user->id);
        if ($q->exists()) {
            $q->delete();
        } else {
            DB::table('followers')->insert(['user_id' => $u->id, 'author_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->activity($user->id, $u->name.' followed you.');
        }

return $this->author($r, $user);
    }

    public function followers(User $user)
    {
        return User::whereIn('id', DB::table('followers')->where('author_id', $user->id)->pluck('user_id'))->get()->map(fn ($u) => $this->publicUser($u));
    }

    public function following(User $user)
    {
        return User::whereIn('id', DB::table('followers')->where('user_id', $user->id)->pluck('author_id'))->get()->map(fn ($u) => $this->publicUser($u));
    }

    public function adminPosts(Request $r)
    {
        $this->administrator($r);

        return $this->listing(Post::query(), $r);
    }

    public function moderate(Request $r, Post $post)
    {
        $actor = $this->administrator($r);
        $d = $r->validate(['status' => 'sometimes|in:published,pending,rejected,draft', 'featured' => 'sometimes|boolean']);
        if (($d['status'] ?? null) === 'published' && $post->scheduled_at?->isFuture()) $d['status'] = 'scheduled';
        $post->update($d);
        if (isset($d['status'])) {
            $this->activity($post->user_id, 'Your story was '.$d['status'].'.');
        }
        $this->audit($actor, 'Moderated story', $post->title.' · '.$post->status);

return $this->payload($post, $r);
    }

    public function users(Request $r)
    {
        $this->administrator($r);

        return User::latest()->get();
    }

    public function block(Request $r, User $user)
    {
        $actor = $this->administrator($r);
        abort_if($user->role === 'admin', 403);
        $user->update($r->validate(['blocked' => 'required|boolean']));
        if ($user->blocked) {
            $user->tokens()->delete();
        }
        $this->audit($actor, $user->blocked ? 'Blocked user' : 'Unblocked user', $user->name);

return $user;
    }

    public function adminComments(Request $r)
    {
        $this->administrator($r);

        return Comment::with('user:id,name')->latest()->get();
    }

    public function deleteComment(Request $r, Comment $comment)
    {
        $actor = $this->administrator($r);
        $comment->delete();
        $this->audit($actor, 'Deleted comment', 'Comment #'.$comment->id);

        return ['ok' => true];
    }

    public function reports(Request $r)
    {
        $this->administrator($r);

        return Report::with(['post:id,title', 'user:id,name'])->latest()->get();
    }

    public function resolve(Request $r, Report $report)
    {
        $actor = $this->administrator($r);
        $report->update(['status' => 'resolved']);
        $this->audit($actor, 'Resolved report', 'Report #'.$report->id);

        return $report;
    }

    public function addCategory(Request $r)
    {
        $actor = $this->administrator($r);
        $d = $r->validate(['name' => 'required|string|max:60|unique:categories']);
        DB::table('categories')->insert($d + ['created_at' => now(), 'updated_at' => now()]);
        $this->audit($actor, 'Created category', $d['name']);

        return $this->categories();
    }

    public function deleteCategory(Request $r,string $name)
    {
        $actor = $this->administrator($r);
        abort_if(Post::where('category',$name)->exists(),422,'Category is in use.');
        DB::table('categories')->where('name',$name)->delete();
        $this->audit($actor, 'Deleted category', $name);

        return $this->categories();
    }
}
