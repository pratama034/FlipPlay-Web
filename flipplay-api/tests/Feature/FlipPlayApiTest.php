<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FlipPlayApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function loginAndGetToken(string $email, string $password = 'password123'): string
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => $email,
            'password' => $password,
        ]);

        $response->assertOk();

        return $response->json('token');
    }

    public function test_public_media_index_and_search_work_without_token(): void
    {
        $this->getJson('/api/media')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'title', 'type', 'genre', 'release_year', 'total_units', 'status', 'description', 'thumbnail', 'thumbnail_url'],
                ],
                'links',
                'meta',
            ]);

        $this->getJson('/api/media?search=Black')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Black Clover');
    }

    public function test_public_media_show_returns_users_relationship(): void
    {
        $media = Media::where('title', 'Black Clover')->firstOrFail();

        $this->getJson("/api/media/{$media->id}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Black Clover')
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'title',
                    'thumbnail',
                    'thumbnail_url',
                    'users' => [
                        '*' => ['id', 'name', 'email', 'role'],
                    ],
                ],
            ]);
    }

    public function test_register_forces_default_user_role_even_when_creator_is_submitted(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Forced Role Tester',
            'email' => 'forced@flipplay.test',
            'password' => 'password123',
            'role' => 'creator',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.role', 'user');

        $this->assertDatabaseHas('users', [
            'email' => 'forced@flipplay.test',
            'role' => 'user',
        ]);
    }

    public function test_login_me_and_logout_invalidate_token(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => 'user@flipplay.com',
            'password' => 'wrong-password',
        ])->assertStatus(401);

        $this->getJson('/api/auth/me')->assertStatus(401);

        $token = $this->loginAndGetToken('user@flipplay.com');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'user@flipplay.com');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/logout')
            ->assertOk();

        auth('api')->forgetUser();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertStatus(401);
    }

    public function test_rbac_blocks_guest_with_401_and_regular_user_with_403_on_creator_studio(): void
    {
        $this->getJson('/api/creator/contents')->assertStatus(401);

        $userToken = $this->loginAndGetToken('user@flipplay.com');

        $this->withHeader('Authorization', "Bearer {$userToken}")
            ->getJson('/api/creator/contents')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Forbidden: Access restricted to creator role');
    }

    public function test_creator_studio_crud_and_thumbnail_upload_lifecycle(): void
    {
        Storage::fake('public');

        $creatorToken = $this->loginAndGetToken('creator@flipplay.com');
        $headers = ['Authorization' => "Bearer {$creatorToken}"];

        // Invalid file type (.pdf) -> 422
        $invalidFile = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');
        $this->withHeaders($headers)
            ->post('/api/creator/contents', [
                'title' => 'Invalid Upload',
                'type' => 'anime',
                'genre' => 'Action',
                'release_year' => 2024,
                'thumbnail' => $invalidFile,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['thumbnail']);

        // Create with valid image -> 201
        $pngContent = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
        $validImage1 = UploadedFile::fake()->createWithContent('cover1.png', $pngContent);
        $createResponse = $this->withHeaders($headers)
            ->post('/api/creator/contents', [
                'title' => 'Solo Leveling',
                'type' => 'anime',
                'genre' => 'Action, Fantasy',
                'release_year' => 2024,
                'total_units' => 12,
                'description' => 'Kisah Sung Jinwoo.',
                'thumbnail' => $validImage1,
            ], ['Accept' => 'application/json']);

        $createResponse->assertCreated()
            ->assertJsonPath('data.title', 'Solo Leveling');

        $contentId = $createResponse->json('data.id');
        $thumb1 = $createResponse->json('data.thumbnail');
        Storage::disk('public')->assertExists($thumb1);

        // Partial update + replace image via POST + _method=PATCH -> 200, old file deleted
        $validImage2 = UploadedFile::fake()->createWithContent('cover2.png', $pngContent);
        $updateResponse = $this->withHeaders($headers)
            ->post("/api/creator/contents/{$contentId}", [
                '_method' => 'PATCH',
                'total_units' => 25,
                'thumbnail' => $validImage2,
            ], ['Accept' => 'application/json']);

        $updateResponse->assertOk()
            ->assertJsonPath('data.total_units', 25);

        $thumb2 = $updateResponse->json('data.thumbnail');
        Storage::disk('public')->assertMissing($thumb1);
        Storage::disk('public')->assertExists($thumb2);

        // Delete content -> 200, image deleted from storage
        $this->withHeaders($headers)
            ->deleteJson("/api/creator/contents/{$contentId}")
            ->assertOk();

        Storage::disk('public')->assertMissing($thumb2);
        $this->assertDatabaseMissing('media', ['id' => $contentId]);
    }

    public function test_protected_user_collection_actions_and_409_404(): void
    {
        $user = User::orderBy('id')->firstOrFail();
        $existingMedia = $user->media()->firstOrFail();
        $unattachedMedia = Media::whereNotIn('id', $user->media()->pluck('media.id'))->firstOrFail();

        $this->getJson("/api/users/{$user->id}/collection")->assertStatus(401);

        $token = $this->loginAndGetToken('user@flipplay.com');
        $headers = ['Authorization' => "Bearer {$token}"];

        $this->withHeaders($headers)
            ->getJson("/api/users/{$user->id}/collection")
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'role', 'collection']]);

        $this->withHeaders($headers)
            ->postJson("/api/users/{$user->id}/collection", ['media_id' => $existingMedia->id])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Media sudah ada di koleksi');

        $this->withHeaders($headers)
            ->postJson("/api/users/{$user->id}/collection", ['media_id' => $unattachedMedia->id])
            ->assertOk();

        $this->withHeaders($headers)
            ->deleteJson("/api/users/{$user->id}/collection/{$unattachedMedia->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Media berhasil dihapus dari koleksi');

        $this->withHeaders($headers)
            ->deleteJson("/api/users/{$user->id}/collection/{$unattachedMedia->id}")
            ->assertStatus(404);
    }

    public function test_returns_404_json_for_missing_media_or_user(): void
    {
        $token = $this->loginAndGetToken('creator@flipplay.com');

        $this->getJson('/api/media/99999')->assertStatus(404);
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/creator/contents/99999')
            ->assertStatus(404);
    }
}
