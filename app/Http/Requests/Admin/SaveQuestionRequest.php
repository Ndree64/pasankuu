<?php

namespace App\Http\Requests\Admin;

use App\Enums\QuestionType;
use App\Models\QuizQuestion;
use App\Models\UnitQuiz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'question_type' => ['required', Rule::enum(QuestionType::class)],
            'question_text' => ['required', 'string'],
            'question_data' => ['required', 'array'],
            'answer_key' => ['required', 'array'],
            'explanation' => ['nullable', 'string'],
            'points' => ['required', 'numeric', 'min:1', 'max:100'],
        ];

        $unitId = $this->resolveQuizUnitId();
        if ($unitId !== null) {
            $rules['primary_lesson_id'] = [
                'required',
                'uuid',
                Rule::exists('lessons', 'id')->where(fn ($q) => $q->where('unit_id', $unitId)),
            ];
        }

        $type = QuestionType::tryFrom((string) $this->input('question_type'));

        if ($type === QuestionType::MultipleChoice) {
            $rules['question_data.options'] = ['required', 'array', 'min:2', 'max:6'];
            $rules['question_data.options.*.id'] = ['required', 'string', 'max:10'];
            $rules['question_data.options.*.label'] = ['required', 'string', 'max:255'];
            $rules['answer_key.correct_option'] = ['required', 'string'];
        } elseif ($type === QuestionType::WordOrder) {
            $rules['question_data.words'] = ['required', 'array', 'min:2', 'max:12'];
            $rules['question_data.words.*.id'] = ['required', 'string', 'max:10'];
            $rules['question_data.words.*.text'] = ['required', 'string', 'max:120'];
            $rules['answer_key.correct_order'] = ['required', 'array', 'min:2'];
            $rules['answer_key.correct_order.*'] = ['required', 'string', 'max:10'];
        } elseif ($type === QuestionType::Matching) {
            $rules['question_data.left_items'] = ['required', 'array', 'min:2', 'max:8'];
            $rules['question_data.left_items.*.id'] = ['required', 'string', 'max:10'];
            $rules['question_data.left_items.*.text'] = ['required', 'string', 'max:255'];
            $rules['question_data.right_items'] = ['required', 'array', 'min:2', 'max:8'];
            $rules['question_data.right_items.*.id'] = ['required', 'string', 'max:10'];
            $rules['question_data.right_items.*.text'] = ['required', 'string', 'max:255'];
            $rules['answer_key.pairs'] = ['required', 'array', 'min:2'];
            $rules['answer_key.pairs.*'] = ['required', 'string'];
        } elseif ($type === QuestionType::FillBlank) {
            $rules['question_data.template'] = ['required', 'string'];
            $rules['question_data.choices'] = ['required', 'array', 'min:2', 'max:6'];
            $rules['question_data.choices.*.id'] = ['required', 'string', 'max:10'];
            $rules['question_data.choices.*.label'] = ['required', 'string', 'max:255'];
            $rules['answer_key.correct_choice'] = ['required', 'string'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $type = QuestionType::tryFrom((string) $this->input('question_type'));
                if ($type === null) {
                    return;
                }

                if ($type === QuestionType::MultipleChoice) {
                    $this->validateMultipleChoice($validator);
                } elseif ($type === QuestionType::WordOrder) {
                    $this->validateWordOrder($validator);
                } elseif ($type === QuestionType::Matching) {
                    $this->validateMatching($validator);
                } elseif ($type === QuestionType::FillBlank) {
                    $this->validateFillBlank($validator);
                }
            },
        ];
    }

    private function resolveQuizUnitId(): ?string
    {
        $quiz = $this->route('quiz');
        if ($quiz instanceof UnitQuiz) {
            return $quiz->unit_id;
        }

        $question = $this->route('question');
        if ($question instanceof QuizQuestion) {
            return $question->quiz?->unit_id;
        }

        return null;
    }

    private function validateMultipleChoice(Validator $validator): void
    {
        $options = $this->input('question_data.options', []);
        if (! is_array($options)) {
            return;
        }

        $optionIds = array_map(fn ($opt) => (string) ($opt['id'] ?? ''), $options);
        if (count($optionIds) !== count(array_unique($optionIds))) {
            $validator->errors()->add('question_data.options', 'Setiap opsi jawaban harus memiliki ID yang unik.');
        }

        $correct = (string) $this->input('answer_key.correct_option', '');
        if ($correct !== '' && ! in_array($correct, $optionIds, true)) {
            $validator->errors()->add('answer_key.correct_option', 'Kunci jawaban harus merujuk ke salah satu ID opsi yang tersedia.');
        }
    }

    private function validateWordOrder(Validator $validator): void
    {
        $words = $this->input('question_data.words', []);
        $correctOrder = $this->input('answer_key.correct_order', []);

        if (! is_array($words) || ! is_array($correctOrder)) {
            return;
        }

        $wordIds = array_map(fn ($word) => (string) ($word['id'] ?? ''), $words);
        if (count($wordIds) !== count(array_unique($wordIds))) {
            $validator->errors()->add('question_data.words', 'Setiap balok kata harus memiliki ID yang unik.');
        }

        $normalizedOrder = array_map('strval', $correctOrder);
        if (count($normalizedOrder) !== count(array_unique($normalizedOrder))) {
            $validator->errors()->add('answer_key.correct_order', 'Setiap balok kata pada kunci urutan hanya boleh digunakan satu kali.');

            return;
        }

        foreach ($normalizedOrder as $wordId) {
            if (! in_array($wordId, $wordIds, true)) {
                $validator->errors()->add('answer_key.correct_order', 'Kunci urutan harus merujuk ke ID balok kata yang tersedia.');

                return;
            }
        }
    }

    private function validateMatching(Validator $validator): void
    {
        $leftItems = $this->input('question_data.left_items', []);
        $rightItems = $this->input('question_data.right_items', []);
        $pairs = $this->input('answer_key.pairs', []);

        if (! is_array($leftItems) || ! is_array($rightItems) || ! is_array($pairs)) {
            return;
        }

        if (count($leftItems) !== count($rightItems)) {
            $validator->errors()->add('question_data.right_items', 'Jumlah item kiri dan kanan harus sama.');
            return;
        }

        $leftIds = array_map(fn ($item) => (string) ($item['id'] ?? ''), $leftItems);
        $rightIds = array_map(fn ($item) => (string) ($item['id'] ?? ''), $rightItems);

        if (count($leftIds) !== count(array_unique($leftIds))) {
            $validator->errors()->add('question_data.left_items', 'Setiap item kiri harus memiliki ID yang unik.');
        }

        if (count($rightIds) !== count(array_unique($rightIds))) {
            $validator->errors()->add('question_data.right_items', 'Setiap item kanan harus memiliki ID yang unik.');
        }

        if (count($pairs) !== count($leftIds)) {
            $validator->errors()->add('answer_key.pairs', 'Setiap item kiri harus dipasangkan tepat satu ke item kanan.');
            return;
        }

        $usedRightIds = [];
        foreach ($leftIds as $leftId) {
            if (! array_key_exists($leftId, $pairs)) {
                $validator->errors()->add('answer_key.pairs', "Pasangan kunci untuk {$leftId} belum ditentukan.");
                return;
            }

            $targetRightId = (string) $pairs[$leftId];
            if (! in_array($targetRightId, $rightIds, true)) {
                $validator->errors()->add('answer_key.pairs', "Target pasangan {$targetRightId} untuk {$leftId} tidak valid.");
                return;
            }

            if (in_array($targetRightId, $usedRightIds, true)) {
                $validator->errors()->add('answer_key.pairs', 'Setiap item kanan hanya boleh menjadi pasangan untuk satu item kiri.');
                return;
            }

            $usedRightIds[] = $targetRightId;
        }
    }

    private function validateFillBlank(Validator $validator): void
    {
        $template = (string) $this->input('question_data.template', '');
        if ($template !== '' && ! str_contains($template, '___')) {
            $validator->errors()->add('question_data.template', 'Kalimat rumpang wajib menyertakan tanda ___ untuk bagian yang kosong.');
        }

        $choices = $this->input('question_data.choices', []);
        if (! is_array($choices)) {
            return;
        }

        $choiceIds = array_map(fn ($ch) => (string) ($ch['id'] ?? ''), $choices);
        if (count($choiceIds) !== count(array_unique($choiceIds))) {
            $validator->errors()->add('question_data.choices', 'Setiap pilihan pengisi harus memiliki ID yang unik.');
        }

        $correct = (string) $this->input('answer_key.correct_choice', '');
        if ($correct !== '' && ! in_array($correct, $choiceIds, true)) {
            $validator->errors()->add('answer_key.correct_choice', 'Kunci jawaban harus merujuk ke salah satu ID pilihan yang tersedia.');
        }
    }
}
