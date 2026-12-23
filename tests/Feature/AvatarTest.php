<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.documents', 'local'));
    }

    protected function photo(int $w = 400, int $h = 300): UploadedFile
    {
        return UploadedFile::fake()->image('foto.png', $w, $h);
    }

    public function test_user_uploads_photo_cropped_to_square_and_shared_in_auth_props(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->post(route('settings.avatar.store'), ['avatar' => $this->photo()])->assertSessionHas('success');

        $u->refresh();
        $this->assertNotNull($u->avatar_path);
        $disk = Storage::disk(config('filesystems.documents', 'local'));
        $disk->assertExists($u->avatar_path);
        [$w, $h, $type] = getimagesizefromstring($disk->get($u->avatar_path));
        $this->assertSame([256, 256, IMAGETYPE_JPEG], [$w, $h, $type]);

        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('auth.user.avatar_url', $u->avatarUrl()));
        $this->get($u->avatarUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_replacing_and_removing_photo_deletes_old_file(): void
    {
        $u = User::factory()->create();
        $disk = Storage::disk(config('filesystems.documents', 'local'));
        $this->actingAs($u)->post(route('settings.avatar.store'), ['avatar' => $this->photo()]);
        $first = $u->refresh()->avatar_path;
        $this->post(route('settings.avatar.store'), ['avatar' => $this->photo(200, 500)]);
        $second = $u->refresh()->avatar_path;
        $this->assertNotSame($first, $second);
        $disk->assertMissing($first);

        $this->delete(route('settings.avatar.destroy'))->assertSessionHas('success');
        $this->assertNull($u->refresh()->avatar_path);
        $disk->assertMissing($second);
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('auth.user.avatar_url', null));
    }

    public function test_rejects_non_image_and_disguised_files(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->post(route('settings.avatar.store'), ['avatar' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')])->assertSessionHasErrors('avatar');
        $fake = UploadedFile::fake()->createWithContent('foto.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->post(route('settings.avatar.store'), ['avatar' => $fake])->assertSessionHasErrors('avatar');
        $this->assertNull($u->refresh()->avatar_path);
    }

    public function test_photo_visible_to_same_account_and_superadmin_only(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner)->post(route('settings.avatar.store'), ['avatar' => $this->photo()]);
        $url = $owner->refresh()->avatarUrl();

        $colleague = User::factory()->create(['account_id' => $owner->account_id]);
        $this->actingAs($colleague)->get($url)->assertOk();
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->actingAs(User::factory()->superadmin()->create())->get($url)->assertOk();
        auth()->logout();
        $this->get($url)->assertRedirect();
    }

    public function test_account_users_list_receives_avatar_url(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('settings.avatar.store'), ['avatar' => $this->photo()]);
        $this->get(route('settings.users'))->assertInertia(fn ($p) => $p->where('users.data.0.avatar_url', $admin->refresh()->avatarUrl()));
    }

    public function test_superadmin_screens_receive_avatar_url(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->post(route('settings.avatar.store'), ['avatar' => $this->photo()]);
        $url = $sa->refresh()->avatarUrl();

        $this->get(route('superadmin.team.index'))->assertInertia(fn ($p) => $p->where('members.0.avatar_url', $url));

        $client = User::factory()->create();
        $this->actingAs($client)->post(route('settings.avatar.store'), ['avatar' => $this->photo()]);
        $this->actingAs($sa)->get(route('superadmin.users.show', $client))->assertInertia(fn ($p) => $p->where('user.avatar_url', $client->refresh()->avatarUrl()));
    }
}
