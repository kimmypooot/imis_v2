<?php

namespace Tests\Feature\HR;

use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** HR-2b: the PDS photo (passport size). */
class PdsPhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    // ── Photo ────────────────────────────────────────────────────────

    public function test_the_photo_is_private(): void
    {
        $employee = $this->employee();
        $user = $employee->user;

        $this->actingAs($user)->post('/my/pds/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 413, 531)])->assertSessionHasNoErrors();
        $livePath = $employee->pdsProfile()->value('photo_path');
        Storage::disk('local')->assertExists($livePath);
        $this->assertStringStartsWith('pds/photos/', $livePath);

        $this->actingAs($user)->get('/my/pds/photo')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->userWith(['pds.view']))->get("/admin/hr/employees/{$employee->id}/pds/photo")->assertOk();
        $this->actingAs(User::factory()->create())->get("/admin/hr/employees/{$employee->id}/pds/photo")->assertForbidden();

        // Replacing it removes the old file.
        $this->actingAs($user)->post('/my/pds/photo', ['photo' => UploadedFile::fake()->image('new.jpg', 413, 531)])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($livePath);
    }

    public function test_photos_must_be_real_images(): void
    {
        $employee = $this->employee();

        $this->actingAs($employee->user)->post('/my/pds/photo', ['photo' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')])
            ->assertSessionHasErrors('photo');
        $this->actingAs($employee->user)->post('/my/pds/photo', ['photo' => UploadedFile::fake()->image('tiny.jpg', 50, 50)])
            ->assertSessionHasErrors('photo');
    }

    public function test_photos_must_be_exactly_passport_size(): void
    {
        $employee = $this->employee();

        // Close is not enough: it must print at exactly 3.5 × 4.5 cm.
        $this->actingAs($employee->user)->post('/my/pds/photo', ['photo' => UploadedFile::fake()->image('big.jpg', 600, 800)])
            ->assertSessionHasErrors(['photo' => 'The photo must be exactly 413 × 531 pixels (passport size, 3.5 × 4.5 cm at 300 dpi). Resize or crop it to that size, then upload it again.']);
        $this->assertNull($employee->pdsProfile()->value('photo_path'));

        $this->actingAs($employee->user)->post('/my/pds/photo', ['photo' => UploadedFile::fake()->image('passport.jpg', 413, 531)])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($employee->pdsProfile()->value('photo_path'));
    }

    /**
     * @param  array<string, mixed>  $user
     */
    private function employee(array $user = []): Employee
    {
        return Employee::factory()->for(User::factory()->state($user))->create();
    }

    /**
     * @param  array<int, string>  $permissions
     * @param  array<string, mixed>  $attributes
     */
    private function userWith(array $permissions, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $role = Role::factory()->create();

        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission], ['display_name' => $permission]));
        }

        $user->roles()->attach($role);

        return $user;
    }
}
