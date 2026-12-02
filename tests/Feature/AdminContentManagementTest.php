<?php

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Enums\UserRole;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\Profile;
use App\Models\QuizQuestion;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\User;
use App\Services\ScoringService;
use Database\Seeders\InitialAdminSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

test('admin can build lesson activities, reorder them, manage validators, and version published edits', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();

    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'material',
        'title' => 'Materi 1',
    ])->assertRedirect();

    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'exercise',
        'title' => 'Latihan 1',
    ])->assertRedirect();

    $activities = LessonActivity::where('lesson_id', $lesson->id)->orderBy('order_number')->get();
    expect($activities)->toHaveCount(2);

    $this->patch("/admin/lessons/{$lesson->id}/activities/reorder", [
        'ordered_ids' => [$activities[1]->id, $activities[0]->id],
    ])->assertRedirect();

    expect($activities[1]->fresh()->order_number)->toBe(1);
    expect($activities[0]->fresh()->order_number)->toBe(2);

    $this->post("/admin/activities/{$activities[1]->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Apa arti kata uji?',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Satu'], ['id' => 'B', 'label' => 'Dua']]],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertRedirect();

    $lesson->update(['status' => ContentStatus::Published]);

    $this->put("/admin/lessons/{$lesson->id}", [
        'title' => 'Judul Revisi',
        'description' => 'Deskripsi baru',
        'objective' => 'Tujuan baru',
    ])->assertRedirect();

    $lesson->refresh();
    expect($lesson->content_version)->toBe(2);
    expect($lesson->status)->toBe(ContentStatus::Draft);

    $this->post('/admin/validators', [
        'full_name' => 'Validator Baru',
        'username' => 'validator_baru',
        'password' => 'password123',
    ])->assertRedirect();

    $newValidator = Profile::where('full_name', 'Validator Baru')->firstOrFail();
    expect($newValidator->role)->toBe(UserRole::Validator);
    expect($newValidator->user->username)->toBe('validator_baru');
    expect($newValidator->user->email)->toBeNull();
    expect($newValidator->is_active)->toBeTrue();

    $this->patch("/admin/validators/{$newValidator->id}/toggle-status")->assertRedirect();
    expect($newValidator->fresh()->is_active)->toBeFalse();
});

test('admin cannot submit unit quiz for review unless it has 15 to 20 questions mapped to unit lessons', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $unit = Unit::where('order_number', 1)->firstOrFail();
    $quiz = UnitQuiz::where('unit_id', $unit->id)->firstOrFail();
    $lesson = Lesson::where('unit_id', $unit->id)->firstOrFail();

    for ($i = 1; $i <= 14; $i++) {
        $this->post("/admin/quizzes/{$quiz->id}/questions", [
            'primary_lesson_id' => $lesson->id,
            'question_type' => QuestionType::MultipleChoice->value,
            'question_text' => "Soal {$i}",
            'question_data' => ['options' => [['id' => 'A', 'label' => 'A'], ['id' => 'B', 'label' => 'B']]],
            'answer_key' => ['correct_option' => 'A'],
            'points' => 10,
        ])->assertRedirect();
    }

    $this->post("/admin/quizzes/{$quiz->id}/submit-review")
        ->assertSessionHasErrors('questions');

    $this->post("/admin/quizzes/{$quiz->id}/questions", [
        'primary_lesson_id' => $lesson->id,
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Soal 15',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'A'], ['id' => 'B', 'label' => 'B']]],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertRedirect();

    $this->post("/admin/quizzes/{$quiz->id}/submit-review")
        ->assertSessionHasNoErrors();

    expect($quiz->fresh()->status)->toBe(ContentStatus::PendingReview);
});

test('admin can save complete material activity with vocabularies and examples', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();

    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'material',
        'title' => 'Materi Awal',
    ])->assertRedirect();

    $materialActivity = LessonActivity::where('lesson_id', $lesson->id)->firstOrFail();

    $this->put("/admin/activities/{$materialActivity->id}/material", [
        'title' => 'Sapaan Pagi Pasan',
        'instruction' => 'Bacalah kosakata dan contoh berikut.',
        'estimated_duration' => 90,
        'content' => 'Materi pengenalan sapaan pagi.',
        'explanation' => 'Digunakan pada situasi formal maupun santai.',
        'vocabularies' => [
            [
                'pasan_word' => 'Tabea',
                'indonesian_meaning' => 'Salam hormat',
                'category' => 'Sapaan',
                'source_note' => 'Tuturan umum',
            ],
        ],
        'examples' => [
            [
                'pasan_text' => 'Tabea tuama',
                'indonesian_translation' => 'Salam hormat bapak',
            ],
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $materialActivity->refresh()->load('material.vocabularies', 'material.examples');
    expect($materialActivity->title)->toBe('Sapaan Pagi Pasan');
    expect($materialActivity->instruction)->toBe('Bacalah kosakata dan contoh berikut.');
    expect($materialActivity->material->estimated_duration)->toBe(90);
    expect($materialActivity->material->vocabularies)->toHaveCount(1);
    expect($materialActivity->material->vocabularies->first()->source_note)->toBe('Tuturan umum');
    expect($materialActivity->material->examples)->toHaveCount(1);
});

test('admin can create all 4 structured question types and scoring service grades each accurately', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();
    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'exercise',
        'title' => 'Latihan 4 Tipe',
    ])->assertRedirect();

    $exercise = LessonActivity::where('lesson_id', $lesson->id)
        ->where('activity_type', ActivityType::Exercise)
        ->firstOrFail();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Apa arti kata Pasan A?',
        'question_data' => [
            'options' => [
                ['id' => 'A', 'label' => 'Pagi'],
                ['id' => 'B', 'label' => 'Malam'],
            ],
        ],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::WordOrder->value,
        'question_text' => "Susun kalimat 'saya juga'",
        'question_data' => [
            'words' => [
                ['id' => 'W1', 'text' => 'ren'],
                ['id' => 'W2', 'text' => "ya'"],
                ['id' => 'W3', 'text' => 'kumu'],
            ],
        ],
        'answer_key' => ['correct_order' => ['W2', 'W1']],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::Matching->value,
        'question_text' => 'Cocokkan pasangan kata berikut',
        'question_data' => [
            'left_items' => [
                ['id' => 'L1', 'text' => 'Kiri 1'],
                ['id' => 'L2', 'text' => 'Kiri 2'],
            ],
            'right_items' => [
                ['id' => 'R1', 'text' => 'Kanan 1'],
                ['id' => 'R2', 'text' => 'Kanan 2'],
            ],
        ],
        'answer_key' => ['pairs' => ['L1' => 'R2', 'L2' => 'R1']],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::FillBlank->value,
        'question_text' => 'Lengkapi kalimat rumpang',
        'question_data' => [
            'template' => '___ kabar hari ini?',
            'choices' => [
                ['id' => 'A', 'label' => 'Apa'],
                ['id' => 'B', 'label' => 'Siapa'],
            ],
        ],
        'answer_key' => ['correct_choice' => 'A'],
        'points' => 10,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $questions = LessonQuestion::where('activity_id', $exercise->id)->orderBy('order_number')->get();
    expect($questions)->toHaveCount(4);

    $scoring = app(ScoringService::class);
    expect($scoring->gradeQuestion($questions[0], ['selected_option' => 'A'])['is_correct'])->toBeTrue();
    expect($scoring->gradeQuestion($questions[1], ['ordered_words' => ['W2', 'W1']])['is_correct'])->toBeTrue();
    expect($scoring->gradeQuestion($questions[1], ['ordered_words' => ['W1', 'W2']])['earned_points'])->toBe(0.0);
    expect($scoring->gradeQuestion($questions[2], ['pairs' => ['L1' => 'R2', 'L2' => 'R1']])['is_correct'])->toBeTrue();
    expect($scoring->gradeQuestion($questions[2], ['pairs' => ['L1' => 'R2', 'L2' => 'R2']])['earned_points'])->toBe(5.0);
    expect($scoring->gradeQuestion($questions[3], ['selected_choice' => 'A'])['is_correct'])->toBeTrue();
});

test('admin rejects malformed question payloads and mismatched activity actions', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $lesson = Lesson::firstOrFail();
    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'material',
        'title' => 'Aktivitas Materi',
    ])->assertRedirect();
    $this->post("/admin/lessons/{$lesson->id}/activities", [
        'activity_type' => 'exercise',
        'title' => 'Aktivitas Latihan',
    ])->assertRedirect();

    $material = LessonActivity::where('lesson_id', $lesson->id)->where('activity_type', ActivityType::Material)->firstOrFail();
    $exercise = LessonActivity::where('lesson_id', $lesson->id)->where('activity_type', ActivityType::Exercise)->firstOrFail();

    // Wrong activity type guards
    $this->post("/admin/activities/{$material->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Tidak boleh di materi',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Satu'], ['id' => 'B', 'label' => 'Dua']]],
        'answer_key' => ['correct_option' => 'A'],
        'points' => 10,
    ])->assertSessionHasErrors('activity');

    $this->put("/admin/activities/{$exercise->id}/material", [
        'content' => 'Tidak boleh di latihan',
    ])->assertSessionHasErrors('activity');

    // Multiple choice with unknown correct_option
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::MultipleChoice->value,
        'question_text' => 'Kunci tidak valid',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Satu'], ['id' => 'B', 'label' => 'Dua']]],
        'answer_key' => ['correct_option' => 'Z'],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.correct_option');

    // Matching with duplicate right target
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::Matching->value,
        'question_text' => 'Pasangan duplikat',
        'question_data' => [
            'left_items' => [['id' => 'L1', 'text' => 'Satu'], ['id' => 'L2', 'text' => 'Dua']],
            'right_items' => [['id' => 'R1', 'text' => 'One'], ['id' => 'R2', 'text' => 'Two']],
        ],
        'answer_key' => ['pairs' => ['L1' => 'R1', 'L2' => 'R1']],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.pairs');

    // Fill blank missing ___ placeholder
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::FillBlank->value,
        'question_text' => 'Tanpa rumpang',
        'question_data' => [
            'template' => 'Kalimat tanpa garis bawah',
            'choices' => [['id' => 'A', 'label' => 'Apa'], ['id' => 'B', 'label' => 'Siapa']],
        ],
        'answer_key' => ['correct_choice' => 'A'],
        'points' => 10,
    ])->assertSessionHasErrors('question_data.template');

    // Word order referencing unknown word ID
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::WordOrder->value,
        'question_text' => 'Urutan ID tidak valid',
        'question_data' => [
            'words' => [['id' => 'W1', 'text' => 'Satu'], ['id' => 'W2', 'text' => 'Dua']],
        ],
        'answer_key' => ['correct_order' => ['W1', 'W9']],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.correct_order');

    // Word order duplicate word ID in correct_order
    $this->post("/admin/activities/{$exercise->id}/questions", [
        'question_type' => QuestionType::WordOrder->value,
        'question_text' => 'Urutan duplikat',
        'question_data' => [
            'words' => [['id' => 'W1', 'text' => 'Satu'], ['id' => 'W2', 'text' => 'Dua']],
        ],
        'answer_key' => ['correct_order' => ['W1', 'W1']],
        'points' => 10,
    ])->assertSessionHasErrors('answer_key.correct_order');
});

test('admin can create additional unit beyond 5 and view units with quiz question counts', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $this->post('/admin/units', [
        'title' => 'Kegiatan di Pasar',
        'description' => 'Kosakata jual beli sehari-hari.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $unit6 = Unit::where('order_number', 6)->firstOrFail();
    expect($unit6->title)->toBe('Kegiatan di Pasar');
    expect($unit6->status)->toBe(ContentStatus::Published);
    expect($unit6->quiz)->not->toBeNull();
    expect($unit6->quiz->status)->toBe(ContentStatus::Draft);
    expect((float) $unit6->quiz->passing_score)->toBe(75.0);

    $this->get('/admin/units')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Units')
        ->has('units', 6)
        ->where('units.5.title', 'Kegiatan di Pasar')
        ->where('units.5.quiz.questions_count', 0)
    );
});

test('admin can delete unit and lesson safely, reindexing remaining order numbers and blocking pending review', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $this->actingAs($admin);

    $unit2 = Unit::where('order_number', 2)->firstOrFail();
    $lesson2 = Lesson::where('unit_id', $unit2->id)->where('order_number', 2)->firstOrFail();

    // Cannot delete pending_review lesson or unit containing one
    $lesson2->update(['status' => ContentStatus::PendingReview]);

    $this->delete("/admin/lessons/{$lesson2->id}")
        ->assertSessionHasErrors('lesson');
    $this->delete("/admin/units/{$unit2->id}")
        ->assertSessionHasErrors('unit');

    // Revert lesson to draft, delete lesson 2, verify remaining lessons reindex 1..4
    $lesson2->update(['status' => ContentStatus::Draft]);
    $this->delete("/admin/lessons/{$lesson2->id}")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Lesson::where('unit_id', $unit2->id)->orderBy('order_number')->pluck('order_number')->all())
        ->toBe([1, 2, 3, 4]);

    // Delete Unit 2, verify remaining units reindex 1..4
    $this->delete("/admin/units/{$unit2->id}")
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Unit::find($unit2->id))->toBeNull();
    expect(Unit::orderBy('order_number')->pluck('order_number')->all())->toBe([1, 2, 3, 4]);
});

test('admin can update unit title and description, rejects empty title, and blocks non-admin', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $validator = User::where('username', 'validator')->firstOrFail();
    $unit1 = Unit::where('order_number', 1)->firstOrFail();

    $this->actingAs($validator)
        ->put("/admin/units/{$unit1->id}", ['title' => 'Tidak Boleh'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->put("/admin/units/{$unit1->id}", ['title' => '   '])
        ->assertSessionHasErrors('title');

    $this->put("/admin/units/{$unit1->id}", [
        'title' => 'Sapaan Dasar Ratahan',
        'description' => 'Deskripsi baru bagian 1.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $unit1->refresh();
    expect($unit1->title)->toBe('Sapaan Dasar Ratahan');
    expect($unit1->description)->toBe('Deskripsi baru bagian 1.');

    $this->get('/admin/units')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Admin/Units')
        ->where('units.0.title', 'Sapaan Dasar Ratahan')
    );
});

test('admin can import lesson questions as independent quiz snapshots across statuses with guards', function () {
    $this->seed([InitialAdminSeeder::class, InitialCurriculumSeeder::class]);

    $admin = User::where('username', 'admin')->firstOrFail();
    $validator = User::where('username', 'validator')->firstOrFail();

    $unit1 = Unit::where('order_number', 1)->firstOrFail();
    $unit2 = Unit::where('order_number', 2)->firstOrFail();
    $quiz1 = UnitQuiz::where('unit_id', $unit1->id)->firstOrFail();

    $lessonDraft = Lesson::where('unit_id', $unit1->id)->where('order_number', 1)->firstOrFail();
    $lessonPublished = Lesson::where('unit_id', $unit1->id)->where('order_number', 2)->firstOrFail();
    $lessonPublished->update(['status' => ContentStatus::Published]);

    $otherUnitLesson = Lesson::where('unit_id', $unit2->id)->where('order_number', 1)->firstOrFail();

    $actDraft = $lessonDraft->activities()->create([
        'activity_type' => ActivityType::Exercise,
        'title' => 'Latihan Draf',
        'order_number' => 1,
        'is_required' => true,
    ]);
    $qMc = $actDraft->questions()->create([
        'question_type' => QuestionType::MultipleChoice,
        'question_text' => 'Soal PG Draf',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'Satu'], ['id' => 'B', 'label' => 'Dua']]],
        'explanation' => 'Penjelasan PG',
        'points' => 10,
        'order_number' => 1,
    ]);
    $qMc->answerKey()->create(['answer_key' => ['correct_option' => 'B']]);

    $actPublished = $lessonPublished->activities()->create([
        'activity_type' => ActivityType::Exercise,
        'title' => 'Latihan Terbit',
        'order_number' => 1,
        'is_required' => true,
    ]);
    $qWordOrder = $actPublished->questions()->create([
        'question_type' => QuestionType::WordOrder,
        'question_text' => 'Soal Susun Kata Terbit',
        'question_data' => ['words' => [['id' => 'W1', 'text' => 'ren'], ['id' => 'W2', 'text' => "ya'"], ['id' => 'W3', 'text' => 'se']]],
        'explanation' => 'Penjelasan Susun Kata',
        'points' => 15,
        'order_number' => 1,
    ]);
    $qWordOrder->answerKey()->create(['answer_key' => ['correct_order' => ['W2', 'W1']]]);

    $actOther = $otherUnitLesson->activities()->create([
        'activity_type' => ActivityType::Exercise,
        'title' => 'Latihan Bagian 2',
        'order_number' => 1,
        'is_required' => true,
    ]);
    $qOtherUnit = $actOther->questions()->create([
        'question_type' => QuestionType::MultipleChoice,
        'question_text' => 'Soal Bagian Lain',
        'question_data' => ['options' => [['id' => 'A', 'label' => 'X'], ['id' => 'B', 'label' => 'Y']]],
        'points' => 10,
        'order_number' => 1,
    ]);
    $qOtherUnit->answerKey()->create(['answer_key' => ['correct_option' => 'A']]);

    // Validator is forbidden (403)
    $this->actingAs($validator)
        ->post("/admin/quizzes/{$quiz1->id}/questions/import", [
            'lesson_question_ids' => [$qMc->id],
        ])
        ->assertForbidden();

    // Admin sees lesson_question_bank on /admin/quizzes
    $this->actingAs($admin)
        ->get("/admin/quizzes?unit_id={$unit1->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Quizzes')
            ->has('lesson_question_bank', 5)
            ->where('lesson_question_bank.0.status', 'draft')
            ->where('lesson_question_bank.0.questions.0.id', $qMc->id)
            ->where('lesson_question_bank.1.status', 'published')
            ->where('lesson_question_bank.1.questions.0.id', $qWordOrder->id)
        );

    // Import across draft & published lessons
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => [$qMc->id, $qWordOrder->id],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $imported = QuizQuestion::with('answerKey')->where('quiz_id', $quiz1->id)->orderBy('order_number')->get();
    expect($imported)->toHaveCount(2);
    expect($imported[0]->primary_lesson_id)->toBe($lessonDraft->id);
    expect($imported[0]->question_text)->toBe('Soal PG Draf');
    expect($imported[0]->answerKey->answer_key)->toBe(['correct_option' => 'B']);
    expect($imported[1]->primary_lesson_id)->toBe($lessonPublished->id);
    expect($imported[1]->question_type)->toBe(QuestionType::WordOrder);
    expect($imported[1]->answerKey->answer_key)->toBe(['correct_order' => ['W2', 'W1']]);

    // Snapshot independence: modifying source question does not mutate quiz copy
    $qMc->update(['question_text' => 'Soal PG Draf Diubah']);
    $qMc->answerKey->update(['answer_key' => ['correct_option' => 'A']]);
    expect($imported[0]->fresh()->question_text)->toBe('Soal PG Draf');
    expect($imported[0]->answerKey->fresh()->answer_key)->toBe(['correct_option' => 'B']);

    // Duplicate copy of same question is allowed
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => [$qWordOrder->id],
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(QuizQuestion::where('quiz_id', $quiz1->id)->count())->toBe(3);

    // Reject cross-unit question
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => [$qOtherUnit->id],
    ])->assertSessionHasErrors('lesson_question_ids');

    // Reject overflow > 20 questions
    $overflowIds = array_fill(0, 18, $qWordOrder->id);
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => $overflowIds,
    ])->assertSessionHasErrors('questions');

    // Reject import when quiz is pending_review
    $quiz1->update(['status' => ContentStatus::PendingReview]);
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => [$qWordOrder->id],
    ])->assertSessionHasErrors('status');

    // Bump version and revert to draft when importing into published quiz
    $quiz1->update(['status' => ContentStatus::Published, 'content_version' => 1]);
    $this->post("/admin/quizzes/{$quiz1->id}/questions/import", [
        'lesson_question_ids' => [$qWordOrder->id],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $quiz1->refresh();
    expect($quiz1->content_version)->toBe(2);
    expect($quiz1->status)->toBe(ContentStatus::Draft);
});
