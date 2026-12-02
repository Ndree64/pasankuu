<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveVocabularyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'pasan_word' => trim((string) $this->input('pasan_word', '')),
            'indonesian_meaning' => trim((string) $this->input('indonesian_meaning', '')),
        ]);
    }

    public function rules(): array
    {
        $current = $this->route('vocabulary');

        return [
            'pasan_word' => ['required', 'string', 'max:200'],
            'indonesian_meaning' => [
                'required',
                'string',
                'max:255',
                Rule::unique('vocabularies', 'indonesian_meaning')
                    ->whereNull('first_lesson_id')
                    ->where('pasan_word', $this->input('pasan_word'))
                    ->ignore($current?->id),
            ],
            'source_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'indonesian_meaning.unique' => 'Entri dengan kata dan arti yang sama sudah ada di kamus.',
        ];
    }
}
