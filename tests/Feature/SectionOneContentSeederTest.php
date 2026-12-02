<?php

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\LessonQuestionAnswerKey;
use App\Models\QuizQuestion;
use App\Models\QuizQuestionAnswerKey;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\User;
use App\Models\Vocabulary;
use App\Services\ScoringService;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\InitialCurriculumSeeder;
use Database\Seeders\SectionOneContentSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('section one content seeder populates lessons 1.1-1.5 and quiz idempotently without leaking dictionary entries', function () {
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class, SectionOneContentSeeder::class]);
    $this->seed([SectionOneContentSeeder::class]);

    $unit1 = Unit::where('order_number', 1)->firstOrFail();
    expect($unit1->title)->toBe('Identitas, Sapaan & Kata Tanya');

    $lessons = Lesson::where('unit_id', $unit1->id)->orderBy('order_number')->get();

    expect($lessons)->toHaveCount(5);
    expect($lessons->every(fn (Lesson $l) => $l->status === ContentStatus::Published))->toBeTrue();

    expect(LessonActivity::where('activity_type', ActivityType::Material)->count())->toBe(10);
    expect(LessonActivity::where('activity_type', ActivityType::Exercise)->count())->toBe(10);
    expect(Vocabulary::whereNotNull('first_lesson_id')->count())->toBe(25);

    expect(LessonQuestion::count())->toBe(30);
    expect(LessonQuestionAnswerKey::count())->toBe(30);
    expect(LessonQuestion::where('question_type', QuestionType::MultipleChoice)->count())->toBe(14);
    expect(LessonQuestion::where('question_type', QuestionType::WordOrder)->count())->toBe(3);
    expect(LessonQuestion::where('question_type', QuestionType::Matching)->count())->toBe(3);
    expect(LessonQuestion::where('question_type', QuestionType::FillBlank)->count())->toBe(10);

    $quiz = UnitQuiz::where('unit_id', $unit1->id)->firstOrFail();
    expect($quiz->status)->toBe(ContentStatus::Published);
    expect(QuizQuestion::where('quiz_id', $quiz->id)->count())->toBe(20);
    expect(QuizQuestion::where('quiz_id', $quiz->id)->where('question_type', QuestionType::WordOrder)->count())->toBe(2);
    expect(QuizQuestionAnswerKey::count())->toBe(20);

    foreach ($lessons as $lesson) {
        $activities = $lesson->activities()->orderBy('order_number')->get();
        expect($activities)->toHaveCount(4);
        expect($activities[0]->activity_type)->toBe(ActivityType::Material);
        expect($activities[1]->activity_type)->toBe(ActivityType::Exercise);
        expect($activities[2]->activity_type)->toBe(ActivityType::Material);
        expect($activities[3]->activity_type)->toBe(ActivityType::Exercise);
        expect(QuizQuestion::where('quiz_id', $quiz->id)->where('primary_lesson_id', $lesson->id)->count())->toBe(4);
    }

    expect(Vocabulary::dictionary()->count())->toBe(0);
});

test('all seeded lesson and quiz questions grade accurately including partial matching', function () {
    $this->seed([InitialCurriculumSeeder::class, SectionOneContentSeeder::class]);

    $scoring = app(ScoringService::class);

    foreach (LessonQuestion::with('answerKey')->get() as $question) {
        $key = $question->answerKey->answer_key;
        $response = match ($question->question_type) {
            QuestionType::MultipleChoice => ['selected_option' => $key['correct_option']],
            QuestionType::WordOrder => ['ordered_words' => $key['correct_order']],
            QuestionType::FillBlank => ['selected_choice' => $key['correct_choice']],
            QuestionType::Matching => ['pairs' => $key['pairs']],
        };

        $graded = $scoring->gradeQuestion($question, $response);
        expect($graded['is_correct'])->toBeTrue();
        expect($graded['earned_points'])->toBe((float) $question->points);

        if ($question->question_type === QuestionType::WordOrder) {
            $wrongOrder = $scoring->gradeQuestion($question, [
                'ordered_words' => array_reverse($key['correct_order']),
            ]);
            expect($wrongOrder['is_correct'])->toBeFalse();
            expect($wrongOrder['earned_points'])->toBe(0.0);
        }

        if ($question->question_type === QuestionType::Matching) {
            $halfPairs = array_slice($key['pairs'], 0, 2, true);
            $partial = $scoring->gradeQuestion($question, ['pairs' => $halfPairs]);
            expect($partial['is_correct'])->toBeFalse();
            expect($partial['earned_points'])->toBe(5.0);
        }
    }

    foreach (QuizQuestion::with('answerKey')->get() as $quizQuestion) {
        $key = $quizQuestion->answerKey->answer_key;
        $response = match ($quizQuestion->question_type) {
            QuestionType::MultipleChoice => ['selected_option' => $key['correct_option']],
            QuestionType::WordOrder => ['ordered_words' => $key['correct_order']],
            QuestionType::FillBlank => ['selected_choice' => $key['correct_choice']],
            QuestionType::Matching => ['pairs' => $key['pairs']],
        };

        $graded = $scoring->gradeQuestion($quizQuestion, $response);
        expect($graded['is_correct'])->toBeTrue();
        expect($graded['earned_points'])->toBe((float) $quizQuestion->points);
    }
});

test('learner can open seeded lesson 1.1 without answer keys in inertia props', function () {
    $this->seed([InitialCurriculumSeeder::class, BadgeSeeder::class, SectionOneContentSeeder::class]);

    $this->post('/register', [
        'full_name' => 'Pelajar Bagian 1',
        'email' => 'pelajar.bagian1@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertRedirect('/learner');

    $user = User::where('email', 'pelajar.bagian1@example.com')->firstOrFail();
    $this->actingAs($user);

    $unit1 = Unit::where('order_number', 1)->firstOrFail();
    $lesson1 = Lesson::where('unit_id', $unit1->id)->where('order_number', 1)->firstOrFail();

    $response = $this->get("/learner/lessons/{$lesson1->id}");
    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Learner/LessonPlayer')
        ->has('activities', 4)
        ->has('activities.1.questions', 3)
        ->has('activities.3.questions', 3)
        ->missing('activities.1.questions.0.answer_key')
        ->missing('activities.1.questions.0.explanation')
        ->missing('activities.3.questions.0.answer_key')
        ->missing('activities.3.questions.0.explanation')
    );

    expect($response->getContent())->not->toContain('correct_option');
    expect($response->getContent())->not->toContain('correct_choice');
    expect($response->getContent())->not->toContain('correct_order');
});
