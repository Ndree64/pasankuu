<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveQuestionRequest;
use App\Models\Lesson;
use App\Models\LessonActivity;
use App\Models\LessonQuestion;
use App\Models\QuizQuestion;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Services\ContentValidationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class QuizController extends Controller
{
    public function __construct(private ContentValidationService $validationService)
    {
    }

    public function index(Request $request): Response
    {
        $units = Unit::orderBy('order_number')->get(['id', 'title', 'order_number']);
        $selectedUnitId = $request->query('unit_id') ?: $units->first()?->id;

        $selectedQuiz = null;
        $unitLessons = [];
        $lessonQuestionBank = [];

        if ($selectedUnitId) {
            $selectedQuiz = UnitQuiz::with(['questions' => fn ($q) => $q->orderBy('order_number'), 'questions.answerKey', 'questions.primaryLesson:id,title,order_number'])
                ->where('unit_id', $selectedUnitId)
                ->first();

            $lessons = Lesson::where('unit_id', $selectedUnitId)
                ->with([
                    'activities' => fn ($q) => $q->where('activity_type', ActivityType::Exercise)->orderBy('order_number'),
                    'activities.questions.answerKey',
                ])
                ->orderBy('order_number')
                ->get();

            $unitLessons = $lessons->map(fn (Lesson $lesson) => [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'order_number' => $lesson->order_number,
            ])->values()->all();

            $lessonQuestionBank = $lessons->map(fn (Lesson $lesson) => [
                'lesson_id' => $lesson->id,
                'order_number' => $lesson->order_number,
                'title' => $lesson->title,
                'status' => $lesson->status->value,
                'questions' => $lesson->activities
                    ->flatMap(fn (LessonActivity $activity) => $activity->questions)
                    ->map(fn (LessonQuestion $q) => [
                        'id' => $q->id,
                        'question_type' => $q->question_type->value,
                        'question_text' => $q->question_text,
                        'question_data' => $q->question_data,
                        'answer_key' => $q->answerKey?->answer_key ?? [],
                        'explanation' => $q->explanation,
                        'points' => $q->points,
                    ])
                    ->values(),
            ])->values();
        }

        return Inertia::render('Admin/Quizzes', [
            'units' => $units,
            'selected_unit_id' => $selectedUnitId,
            'unit_lessons' => $unitLessons,
            'lesson_question_bank' => $lessonQuestionBank,
            'selected_quiz' => $selectedQuiz ? [
                'id' => $selectedQuiz->id,
                'unit_id' => $selectedQuiz->unit_id,
                'title' => $selectedQuiz->title,
                'description' => $selectedQuiz->description,
                'passing_score' => $selectedQuiz->passing_score,
                'content_version' => $selectedQuiz->content_version,
                'status' => $selectedQuiz->status->value,
                'is_locked' => $selectedQuiz->status === ContentStatus::PendingReview,
                'questions' => $selectedQuiz->questions->map(fn (QuizQuestion $q) => [
                    'id' => $q->id,
                    'primary_lesson_id' => $q->primary_lesson_id,
                    'primary_lesson_title' => $q->primaryLesson?->title,
                    'question_type' => $q->question_type->value,
                    'question_text' => $q->question_text,
                    'question_data' => $q->question_data,
                    'answer_key' => $q->answerKey?->answer_key ?? [],
                    'explanation' => $q->explanation,
                    'points' => $q->points,
                    'order_number' => $q->order_number,
                ])->values(),
            ] : null,
        ]);
    }

    public function storeQuestion(SaveQuestionRequest $request, UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->prepareForEdit($quiz);

        if ($quiz->questions()->count() >= 20) {
            return back()->withErrors([
                'questions' => 'Kuis Bagian maksimal memiliki 20 soal.',
            ]);
        }

        $validated = $request->validated();

        DB::transaction(function () use ($quiz, $validated) {
            $nextOrder = (int) $quiz->questions()->max('order_number') + 1;
            $question = $quiz->questions()->create([
                'primary_lesson_id' => $validated['primary_lesson_id'],
                'question_type' => $validated['question_type'],
                'question_text' => $validated['question_text'],
                'question_data' => $validated['question_data'],
                'explanation' => $validated['explanation'] ?? null,
                'points' => $validated['points'],
                'order_number' => $nextOrder,
            ]);

            $question->answerKey()->create([
                'answer_key' => $validated['answer_key'],
            ]);
        });

        return back()->with('success', 'Soal kuis berhasil ditambahkan.');
    }

    public function importQuestions(Request $request, UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->ensureEditable($quiz);

        $validated = $request->validate([
            'lesson_question_ids' => ['required', 'array', 'min:1'],
            'lesson_question_ids.*' => ['required', 'uuid'],
        ], [
            'lesson_question_ids.required' => 'Pilih minimal satu soal pelajaran untuk disalin ke kuis.',
            'lesson_question_ids.min' => 'Pilih minimal satu soal pelajaran untuk disalin ke kuis.',
        ]);

        $requestedIds = $validated['lesson_question_ids'];
        $sources = LessonQuestion::with(['activity.lesson:id,unit_id', 'answerKey'])
            ->whereIn('id', $requestedIds)
            ->whereHas('activity.lesson', fn ($q) => $q->where('unit_id', $quiz->unit_id))
            ->get()
            ->keyBy('id');

        foreach ($requestedIds as $id) {
            if (! $sources->has($id)) {
                return back()->withErrors([
                    'lesson_question_ids' => 'Hanya soal dari pelajaran pada bagian yang sama yang dapat disalin ke kuis ini.',
                ]);
            }
        }

        $currentCount = $quiz->questions()->count();
        $incomingCount = count($requestedIds);

        if ($currentCount + $incomingCount > 20) {
            $remaining = max(0, 20 - $currentCount);

            return back()->withErrors([
                'questions' => "Kuis Bagian maksimal memiliki 20 soal (sisa slot saat ini: {$remaining} soal).",
            ]);
        }

        DB::transaction(function () use ($quiz, $requestedIds, $sources) {
            $this->validationService->bumpVersionIfPublished($quiz);
            $nextOrder = (int) $quiz->questions()->max('order_number') + 1;

            foreach ($requestedIds as $sourceId) {
                $source = $sources->get($sourceId);

                $question = $quiz->questions()->create([
                    'primary_lesson_id' => $source->activity->lesson_id,
                    'question_type' => $source->question_type,
                    'question_text' => $source->question_text,
                    'question_data' => $source->question_data,
                    'explanation' => $source->explanation,
                    'points' => $source->points,
                    'order_number' => $nextOrder++,
                ]);

                $question->answerKey()->create([
                    'answer_key' => $source->answerKey?->answer_key ?? [],
                ]);
            }
        });

        return back()->with('success', "{$incomingCount} soal pelajaran berhasil disalin ke Kuis Bagian.");
    }

    public function updateQuestion(SaveQuestionRequest $request, QuizQuestion $question): RedirectResponse
    {
        $quiz = $question->quiz;
        $this->validationService->prepareForEdit($quiz);

        $validated = $request->validated();

        DB::transaction(function () use ($question, $validated) {
            $question->update([
                'primary_lesson_id' => $validated['primary_lesson_id'],
                'question_type' => $validated['question_type'],
                'question_text' => $validated['question_text'],
                'question_data' => $validated['question_data'],
                'explanation' => $validated['explanation'] ?? null,
                'points' => $validated['points'],
            ]);

            $question->answerKey()->updateOrCreate(
                ['question_id' => $question->id],
                ['answer_key' => $validated['answer_key']]
            );
        });

        return back()->with('success', 'Soal kuis berhasil diperbarui.');
    }

    public function destroyQuestion(QuizQuestion $question): RedirectResponse
    {
        $quiz = $question->quiz;
        $this->validationService->prepareForEdit($quiz);

        DB::transaction(function () use ($question, $quiz) {
            $question->delete();
            $remaining = $quiz->questions()->orderBy('order_number')->get();
            foreach ($remaining as $index => $item) {
                $item->update(['order_number' => $index + 1]);
            }
        });

        return back()->with('success', 'Soal kuis berhasil dihapus.');
    }

    public function submitReview(Request $request, UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->submitForReview($quiz, $request->user()->profile);

        return back()->with('success', 'Kuis Bagian berhasil diajukan ke antrean tinjauan Validator.');
    }

    public function cancelReview(UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->cancelReview($quiz);

        return back()->with('success', 'Pengajuan tinjauan Kuis Bagian dibatalkan.');
    }

    public function publish(UnitQuiz $quiz): RedirectResponse
    {
        $this->validationService->publish($quiz);

        return back()->with('success', 'Kuis Bagian berhasil diterbitkan ke Pelajar.');
    }
}
