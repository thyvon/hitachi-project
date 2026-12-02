<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('public');

    Role::findOrCreate('admin', 'sanctum');
    Role::findOrCreate('staff', 'sanctum');
    Permission::findOrCreate('users.manage', 'sanctum');

    $this->admin = User::factory()->create(['email' => 'admin@hitachi.local']);
    $this->admin->assignRole('admin');
    $this->admin->givePermissionTo('users.manage');

    $this->staff = User::factory()->create(['email' => 'staff@hitachi.local']);
    $this->staff->assignRole('staff');

    $this->other = User::factory()->create(['email' => 'other@hitachi.local']);
    $this->other->assignRole('staff');
});

it('lets an admin upload a signature for a user', function () {
    $response = $this->actingAs($this->admin, 'sanctum')
        ->post("/api/v1/users/{$this->staff->getKey()}/signature", [
            'image' => UploadedFile::fake()->image('signature.png', 64, 64),
        ]);

    $response->assertOk()
        ->assertJsonStructure(['data' => ['id', 'name', 'email', 'avatar', 'signature', 'isActive']]);

    $path = $this->staff->refresh()->signature_path;

    expect($path)->toStartWith('signatures/user_'.$this->staff->getKey().'_')
        ->and(Storage::disk('public')->exists($path))->toBeTrue()
        ->and($response->json('data.signature'))->toBe(Storage::disk('public')->url($path));
});

it('lets a user upload their own signature', function () {
    $this->actingAs($this->staff, 'sanctum')
        ->post("/api/v1/users/{$this->staff->getKey()}/signature", [
            'image' => UploadedFile::fake()->image('signature.png', 64, 64),
        ])
        ->assertOk();

    expect($this->staff->refresh()->signature_path)->not->toBeNull();
});

it('keeps superseded signature files on re-upload so printed snapshots still resolve', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->post("/api/v1/users/{$this->staff->getKey()}/signature", [
            'image' => UploadedFile::fake()->image('first.png', 64, 64),
        ])->assertOk();

    $firstPath = $this->staff->refresh()->signature_path;

    $this->actingAs($this->admin, 'sanctum')
        ->post("/api/v1/users/{$this->staff->getKey()}/signature", [
            'image' => UploadedFile::fake()->image('second.png', 64, 64),
        ])->assertOk();

    $secondPath = $this->staff->refresh()->signature_path;

    expect($secondPath)->not->toBe($firstPath)
        ->and(Storage::disk('public')->exists($secondPath))->toBeTrue()
        ->and(Storage::disk('public')->exists($firstPath))->toBeTrue();
});

it('rejects non-image and oversized files with the 422 envelope', function () {
    $this->actingAs($this->admin, 'sanctum')
        ->post("/api/v1/users/{$this->staff->getKey()}/signature", [
            'image' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ])
        ->assertStatus(422)
        ->assertJsonPath('statusCode', 422)
        ->assertJsonStructure(['statusCode', 'message', 'error', 'correlationId', 'errors']);

    $this->actingAs($this->admin, 'sanctum')
        ->post("/api/v1/users/{$this->staff->getKey()}/signature", [
            'image' => UploadedFile::fake()->image('huge.jpg', 64, 64)->size(3000),
        ])
        ->assertStatus(422)
        ->assertJsonPath('statusCode', 422)
        ->assertJsonStructure(['statusCode', 'message', 'error', 'correlationId', 'errors']);

    expect($this->staff->refresh()->signature_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles('signatures'))->toBeEmpty();
});

it('forbids a staff user from changing the signature of another user', function () {
    $this->actingAs($this->staff, 'sanctum')
        ->post("/api/v1/users/{$this->other->getKey()}/signature", [
            'image' => UploadedFile::fake()->image('signature.png', 64, 64),
        ])
        ->assertStatus(403);

    expect($this->other->refresh()->signature_path)->toBeNull()
        ->and(Storage::disk('public')->allFiles('signatures'))->toBeEmpty();
});

it('requires authentication', function () {
    $this->postJson("/api/v1/users/{$this->staff->getKey()}/signature")
        ->assertStatus(401);
});
