<?php

namespace Database\Seeders;

use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/demo.json'), true);
        User::firstOrCreate(['email' => 'admin@blogsphere.test'], ['name' => 'Admin', 'password' => 'password', 'role' => 'admin']);
        $writer = User::firstOrCreate(['email' => 'writer@blogsphere.test'], ['name' => 'Israil', 'password' => 'password', 'role' => 'user']);
        $authors = [1 => $writer];
        foreach ($data['authors'] as $a) {
            $authors[$a['id']] = User::firstOrCreate(['email' => 'author'.$a['id'].'@blogsphere.test'], ['name' => $a['name'], 'bio' => $a['bio'], 'password' => 'password']);
        }
        foreach ($data['categories'] as $c) {
            DB::table('categories')->updateOrInsert(['name' => $c], ['created_at' => now(), 'updated_at' => now()]);
        }
        foreach ($data['posts'] as $p) {
            Post::firstOrCreate(['title' => $p['title']], ['user_id' => $authors[$p['user']['id']]->id, 'category' => $p['category'], 'excerpt' => $p['excerpt'], 'content' => $p['content'], 'image' => $p['image'], 'featured' => $p['featured'] ?? false, 'status' => 'published', 'reading_time' => $p['reading_time'], 'views' => $p['views']]);
        }
    }
}
