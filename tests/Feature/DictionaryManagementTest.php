<?php

use App\Enums\ContentStatus;
use App\Enums\UserRole;
use App\Models\Lesson;
use App\Models\Profile;
use App\Models\User;
use App\Models\Vocabulary;
use Database\Seeders\InitialAdminSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

test('admin inputs dictionary entry, validator approves it, and learner sees it alphabetically', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $validator = User::where('username', 'validator')->firstOrFail();
    $learner = User::create(['email' => 'kamus@example.com', 'password' => Hash::make('password123')]);
    Profile::create(['id' => $learner->id, 'full_name' => 'Pelajar Kamus', 'role' => UserRole::Learner, 'is_active' => true]);

    $this->actingAs($admin)
        ->post('/admin/kamus', ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat', 'source_note' => 'Tuturan umum'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
    $this->post('/admin/kamus', ['pasan_word' => 'Aya', 'indonesian_meaning' => 'Ayam'])->assertSessionHasNoErrors();

    $this->post('/admin/kamus', ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat'])
        ->assertSessionHasErrors('indonesian_meaning');

    $entry = Vocabulary::dictionary()->where('pasan_word', 'Tabea')->firstOrFail();
    expect($entry->validation_status)->toBe(ContentStatus::Draft);

    $this->actingAs($learner)->get('/learner/kamus')->assertInertia(fn (Assert $page) => $page->has('vocabularies', 0));

    $this->actingAs($admin)->post("/admin/kamus/{$entry->id}/submit-review")->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::PendingReview);

    $this->put("/admin/kamus/{$entry->id}", ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam'])
        ->assertSessionHasErrors('status');

    $this->actingAs($validator)->post("/validator/kamus/{$entry->id}/request-changes")->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::ChangesRequested);

    $this->actingAs($admin)->post("/admin/kamus/{$entry->id}/submit-review");
    $this->actingAs($validator)->post("/validator/kamus/{$entry->id}/approve")->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::Approved);

    $aya = Vocabulary::dictionary()->where('pasan_word', 'Aya')->firstOrFail();
    $this->actingAs($admin)->post("/admin/kamus/{$aya->id}/submit-review");
    $this->actingAs($validator)->post("/validator/kamus/{$aya->id}/approve");

    $this->actingAs($learner)->get('/learner/kamus')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/Dictionary')
        ->has('vocabularies', 2)
        ->where('vocabularies.0.pasan_word', 'Aya')
        ->where('vocabularies.1.pasan_word', 'Tabea')
        ->where('letters', ['A', 'T'])
    );

    $this->get('/learner/kamus?letter=T')->assertInertia(fn (Assert $page) => $page
        ->has('vocabularies', 1)
        ->where('vocabularies.0.pasan_word', 'Tabea')
    );

    // Mengubah entri yang sudah disetujui mengembalikannya ke Draf dan menyembunyikannya dari Pelajar.
    $this->actingAs($admin)->put("/admin/kamus/{$entry->id}", ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat bapak'])
        ->assertSessionHasNoErrors();
    expect($entry->fresh()->validation_status)->toBe(ContentStatus::Draft);

    $this->actingAs($learner)->get('/learner/kamus')->assertInertia(fn (Assert $page) => $page->has('vocabularies', 1));
});

test('lesson material vocabulary stays out of the dictionary and is removed with its lesson', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();
    $this->post("/admin/lessons/{$lesson->id}/activities", ['activity_type' => 'material', 'title' => 'Materi'])->assertRedirect();
    $activity = $lesson->activities()->firstOrFail();

    $this->put("/admin/activities/{$activity->id}/material", [
        'content' => 'Isi materi',
        'vocabularies' => [['pasan_word' => 'Tabea', 'indonesian_meaning' => 'Salam hormat']],
    ])->assertSessionHasNoErrors();

    expect(Vocabulary::count())->toBe(1);
    expect(Vocabulary::dictionary()->count())->toBe(0);

    $this->get('/admin/kamus')->assertInertia(fn (Assert $page) => $page->has('vocabularies', 0));

    $this->delete("/admin/lessons/{$lesson->id}")->assertSessionHasNoErrors();
    expect(Vocabulary::count())->toBe(0);
});
