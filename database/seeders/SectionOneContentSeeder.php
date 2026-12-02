<?php

namespace Database\Seeders;

use App\Enums\ActivityType;
use App\Enums\ContentStatus;
use App\Enums\QuestionType;
use App\Models\Lesson;
use App\Models\MaterialExample;
use App\Models\Unit;
use App\Models\UnitQuiz;
use App\Models\Vocabulary;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SectionOneContentSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $unit1 = Unit::where('order_number', 1)->firstOrFail();
            $unit1->update([
                'title' => 'Identitas, Sapaan & Kata Tanya',
                'description' => "Mengenal kata ganti orang, kata sandang 'i', salam harian, menanyakan kabar, keberadaan, perpisahan, kata tanya dasar, dan perkenalan diri.",
                'status' => ContentStatus::Published,
            ]);

            $quiz = UnitQuiz::where('unit_id', $unit1->id)->firstOrFail();

            $lessonDefinitions = $this->lessonDefinitions();
            $quizQuestions = [];

            foreach ($lessonDefinitions as $orderNumber => $definition) {
                $lesson = Lesson::updateOrCreate(
                    [
                        'unit_id' => $unit1->id,
                        'order_number' => $orderNumber,
                    ],
                    [
                        'title' => $definition['title'],
                        'description' => $definition['description'],
                        'objective' => $definition['objective'],
                        'content_version' => 1,
                        'status' => ContentStatus::Published,
                    ]
                );

                $this->resetLessonContent($lesson);

                $activityOrder = 1;
                foreach ($definition['segments'] as $segment) {
                    $materialActivity = $lesson->activities()->create([
                        'activity_type' => ActivityType::Material,
                        'title' => $segment['material_title'],
                        'instruction' => 'Pelajari kosakata dan catatan baca berikut sebelum melanjutkan ke latihan.',
                        'order_number' => $activityOrder++,
                        'is_required' => true,
                    ]);

                    $material = $materialActivity->material()->create([
                        'content' => $segment['material_content'],
                        'explanation' => $segment['material_explanation'],
                        'estimated_duration' => 3,
                    ]);

                    foreach ($segment['vocabularies'] as $vocabIndex => $vocabData) {
                        $vocab = Vocabulary::create([
                            'unit_id' => $unit1->id,
                            'first_lesson_id' => $lesson->id,
                            'pasan_word' => $vocabData['pasan_word'],
                            'indonesian_meaning' => $vocabData['indonesian_meaning'],
                            'category' => $vocabData['category'],
                            'source_note' => 'Materi Modul 1 Bahasa Pasan (Ratahan)',
                            'validation_status' => ContentStatus::Approved,
                        ]);

                        $material->vocabularies()->attach($vocab->id, [
                            'id' => Str::uuid()->toString(),
                            'order_number' => $vocabIndex + 1,
                        ]);
                    }

                    foreach ($segment['examples'] as $exampleIndex => $exampleData) {
                        MaterialExample::create([
                            'material_id' => $material->id,
                            'pasan_text' => $exampleData['pasan_text'],
                            'indonesian_translation' => $exampleData['indonesian_translation'],
                            'order_number' => $exampleIndex + 1,
                        ]);
                    }

                    $exerciseActivity = $lesson->activities()->create([
                        'activity_type' => ActivityType::Exercise,
                        'title' => $segment['exercise_title'],
                        'instruction' => 'Jawab seluruh 3 soal latihan berikut sebelum melanjutkan.',
                        'order_number' => $activityOrder++,
                        'is_required' => true,
                    ]);

                    foreach ($segment['questions'] as $questionIndex => $questionData) {
                        $question = $exerciseActivity->questions()->create([
                            'question_type' => $questionData['question_type'],
                            'question_text' => $questionData['question_text'],
                            'question_data' => $questionData['question_data'],
                            'explanation' => $questionData['explanation'],
                            'points' => 10.00,
                            'order_number' => $questionIndex + 1,
                        ]);

                        $question->answerKey()->create([
                            'answer_key' => $questionData['answer_key'],
                        ]);

                        if ($questionData['in_quiz'] ?? false) {
                            $quizQuestions[] = [
                                'primary_lesson_id' => $lesson->id,
                                'question_type' => $questionData['question_type'],
                                'question_text' => $questionData['question_text'],
                                'question_data' => $questionData['question_data'],
                                'explanation' => $questionData['explanation'],
                                'answer_key' => $questionData['answer_key'],
                            ];
                        }
                    }
                }
            }

            $quiz->update([
                'title' => "Kuis Bagian 1: {$unit1->title}",
                'description' => 'Evaluasi pemahaman seluruh materi pada Bagian 1.',
                'passing_score' => 75.00,
                'content_version' => 1,
                'status' => ContentStatus::Published,
            ]);

            $quiz->questions()->delete();

            foreach ($quizQuestions as $quizIndex => $quizItem) {
                $quizQuestion = $quiz->questions()->create([
                    'primary_lesson_id' => $quizItem['primary_lesson_id'],
                    'question_type' => $quizItem['question_type'],
                    'question_text' => $quizItem['question_text'],
                    'question_data' => $quizItem['question_data'],
                    'explanation' => $quizItem['explanation'],
                    'points' => 5.00,
                    'order_number' => $quizIndex + 1,
                ]);

                $quizQuestion->answerKey()->create([
                    'answer_key' => $quizItem['answer_key'],
                ]);
            }
        });
    }

    private function resetLessonContent(Lesson $lesson): void
    {
        $lesson->activities()->delete();
        Vocabulary::where('first_lesson_id', $lesson->id)->delete();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lessonDefinitions(): array
    {
        return [
            1 => [
                'title' => 'Kata Ganti Tunggal & Jamak Awal',
                'description' => "Mengenal kata ganti orang tunggal ('i ya'', 'i kau', 'i se') serta perbedaan bentuk jamak 'i kami' dan 'i kite'.",
                'objective' => "Pelajar mampu membedakan kata ganti tunggal dan kata ganti jamak orang pertama ('i kami' vs 'i kite').",
                'segments' => [
                    [
                        'material_title' => "Kartu Materi 1: Kata Ganti Tunggal & Sandang 'i'",
                        'material_content' => "Dalam bahasa Ratahan, kata ganti orang selalu diawali kata sandang 'i'. Khusus 'i ya'' (aku), huruf 'i' sering luluh menjadi ya'.",
                        'material_explanation' => "Catatan Baca: Tanda petik (') pada ya' dibaca sebagai henti singkat (glotal).",
                        'vocabularies' => [
                            ['pasan_word' => "i ya'", 'indonesian_meaning' => 'aku / saya', 'category' => 'Kata Ganti'],
                            ['pasan_word' => 'i kau', 'indonesian_meaning' => 'engkau', 'category' => 'Kata Ganti'],
                            ['pasan_word' => 'i se', 'indonesian_meaning' => 'ia / dia', 'category' => 'Kata Ganti'],
                        ],
                        'examples' => [
                            ['pasan_text' => "i ya'", 'indonesian_translation' => 'aku / saya'],
                            ['pasan_text' => 'i se', 'indonesian_translation' => 'ia / dia'],
                        ],
                        'exercise_title' => 'Latihan 1.1A: Kata Ganti Tunggal',
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti kata ganti 'i kau'?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Aku'],
                                        ['id' => 'B', 'label' => 'Engkau'],
                                        ['id' => 'C', 'label' => 'Ia'],
                                        ['id' => 'D', 'label' => 'Mereka'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'i kau' berarti Engkau.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Bagaimana mengatakan 'ia / dia' dalam bahasa Ratahan?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => "i ya'"],
                                        ['id' => 'B', 'label' => 'i kau'],
                                        ['id' => 'C', 'label' => 'i se'],
                                        ['id' => 'D', 'label' => "ya'"],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'C'],
                                'explanation' => "Kata ganti untuk 'ia / dia' dalam bahasa Ratahan adalah 'i se'.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi kata ganti untuk 'aku / saya':",
                                'question_data' => [
                                    'template' => 'i ___',
                                    'choices' => [
                                        ['id' => 'A', 'label' => "ya'"],
                                        ['id' => 'B', 'label' => 'kau'],
                                        ['id' => 'C', 'label' => 'se'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Aku / saya dalam bahasa Ratahan adalah i ya'.",
                                'in_quiz' => false,
                            ],
                        ],
                    ],
                    [
                        'material_title' => "Kartu Materi 2: Kata Ganti 'i kami' & 'i kite'",
                        'material_content' => "Bedakan dua bentuk jamak orang pertama: 'i kami' (tidak menyertakan lawan bicara) dan 'i kite' (menyertakan lawan bicara).",
                        'material_explanation' => "Catatan Baca: Keduanya tetap memakai kata sandang 'i' di depan.",
                        'vocabularies' => [
                            ['pasan_word' => 'i kami', 'indonesian_meaning' => 'kami', 'category' => 'Kata Ganti'],
                            ['pasan_word' => 'i kite', 'indonesian_meaning' => 'kita', 'category' => 'Kata Ganti'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'i kami', 'indonesian_translation' => 'kami (tidak menyertakan lawan bicara)'],
                            ['pasan_text' => 'i kite', 'indonesian_translation' => 'kita (menyertakan lawan bicara)'],
                        ],
                        'exercise_title' => "Latihan 1.1B: Kata Ganti 'i kami' & 'i kite'",
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti kata ganti 'i kami'?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Aku / saya'],
                                        ['id' => 'B', 'label' => 'Engkau'],
                                        ['id' => 'C', 'label' => 'Kami'],
                                        ['id' => 'D', 'label' => 'Kita'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'C'],
                                'explanation' => "'i kami' berarti Kami (tidak menyertakan lawan bicara).",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi kata ganti untuk 'kita' (termasuk lawan bicara):",
                                'question_data' => [
                                    'template' => 'i ___',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'kite'],
                                        ['id' => 'B', 'label' => 'kami'],
                                        ['id' => 'C', 'label' => 'kau'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Bentuk 'kita' yang menyertakan lawan bicara adalah i kite.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Manakah kata ganti untuk 'kita' (termasuk lawan bicara)?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'i kami'],
                                        ['id' => 'B', 'label' => 'i kite'],
                                        ['id' => 'C', 'label' => 'i kau'],
                                        ['id' => 'D', 'label' => 'i se'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'i kite' berarti kita (menyertakan lawan bicara).",
                                'in_quiz' => false,
                            ],
                        ],
                    ],
                ],
            ],
            2 => [
                'title' => "Kata Ganti Jamak & Sandang 'i'",
                'description' => "Mempelajari kata ganti jamak 'i kumu' dan 'i mangase', serta penggunaan kata sandang 'i' pada nama pribadi, jabatan, dan partikel 'ren'.",
                'objective' => "Pelajar mampu menggunakan 'i kumu', 'i mangase', sandang nama/jabatan dengan 'i', dan ungkapan 'ya'' ren'.",
                'segments' => [
                    [
                        'material_title' => "Kartu Materi 1: Kata Ganti 'i kumu' & 'i mangase'",
                        'material_content' => "Lengkapi kata ganti jamak untuk orang kedua ('i kumu') dan orang ketiga ('i mangase').",
                        'material_explanation' => "Catatan Baca: Semua kata ganti orang dalam bahasa Ratahan diawali sandang 'i'.",
                        'vocabularies' => [
                            ['pasan_word' => 'i kumu', 'indonesian_meaning' => 'kamu sekalian', 'category' => 'Kata Ganti'],
                            ['pasan_word' => 'i mangase', 'indonesian_meaning' => 'mereka', 'category' => 'Kata Ganti'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'i kumu', 'indonesian_translation' => 'kamu sekalian'],
                            ['pasan_text' => 'i mangase', 'indonesian_translation' => 'mereka'],
                        ],
                        'exercise_title' => 'Latihan 1.2A: Kata Ganti Jamak',
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Terjemahan yang tepat untuk 'mereka' adalah...",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'i kami'],
                                        ['id' => 'B', 'label' => 'i kite'],
                                        ['id' => 'C', 'label' => 'i kumu'],
                                        ['id' => 'D', 'label' => 'i mangase'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'D'],
                                'explanation' => "'i mangase' berarti mereka.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::Matching,
                                'question_text' => 'Cocokkan kata ganti dengan artinya:',
                                'question_data' => [
                                    'left_items' => [
                                        ['id' => 'L1', 'text' => 'i kami'],
                                        ['id' => 'L2', 'text' => 'i kite'],
                                        ['id' => 'L3', 'text' => 'i kumu'],
                                        ['id' => 'L4', 'text' => "i ya'"],
                                    ],
                                    'right_items' => [
                                        ['id' => 'R1', 'text' => 'Kita'],
                                        ['id' => 'R2', 'text' => 'Aku / saya'],
                                        ['id' => 'R3', 'text' => 'Kami'],
                                        ['id' => 'R4', 'text' => 'Kamu sekalian'],
                                    ],
                                ],
                                'answer_key' => [
                                    'pairs' => [
                                        'L1' => 'R3',
                                        'L2' => 'R1',
                                        'L3' => 'R4',
                                        'L4' => 'R2',
                                    ],
                                ],
                                'explanation' => "i kami = Kami, i kite = Kita, i kumu = Kamu sekalian, i ya' = Aku / saya.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti kata ganti 'i kumu'?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Kami'],
                                        ['id' => 'B', 'label' => 'Kita'],
                                        ['id' => 'C', 'label' => 'Kamu sekalian'],
                                        ['id' => 'D', 'label' => 'Mereka'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'C'],
                                'explanation' => "'i kumu' berarti Kamu (sekalian).",
                                'in_quiz' => false,
                            ],
                        ],
                    ],
                    [
                        'material_title' => "Kartu Materi 2: Kata Sandang Nama, Jabatan & 'ren'",
                        'material_content' => "Kata sandang 'i' juga dipakai di depan nama pribadi dan jabatan. Tambahkan 'ren' untuk menyatakan 'juga'.",
                        'material_explanation' => 'Catatan Baca: Contoh jabatan lain: i kapala skola (kepala sekolah).',
                        'vocabularies' => [
                            ['pasan_word' => 'i Alek', 'indonesian_meaning' => 'si Alek', 'category' => 'Kata Sandang'],
                            ['pasan_word' => 'i kuntua', 'indonesian_meaning' => 'hukum tua / kepala desa', 'category' => 'Jabatan'],
                            ['pasan_word' => 'ren', 'indonesian_meaning' => 'juga', 'category' => 'Partikel'],
                            ['pasan_word' => "ya' ren", 'indonesian_meaning' => 'saya juga', 'category' => 'Ungkapan'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'i Alek', 'indonesian_translation' => 'si Alek'],
                            ['pasan_text' => "ya' ren", 'indonesian_translation' => 'saya juga'],
                        ],
                        'exercise_title' => "Latihan 1.2B: Kata Sandang Nama, Jabatan & 'ren'",
                        'questions' => [
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi kata sandang yang tepat untuk menyebut nama 'si Wulan':",
                                'question_data' => [
                                    'template' => '___ Wulan',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'i'],
                                        ['id' => 'B', 'label' => 'su'],
                                        ['id' => 'C', 'label' => 'si'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Kata sandang di depan nama pribadi adalah 'i' (i Wulan).",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti ungkapan 'i kuntua'?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Si guru'],
                                        ['id' => 'B', 'label' => 'Hukum tua / kepala desa'],
                                        ['id' => 'C', 'label' => 'Anak-anak'],
                                        ['id' => 'D', 'label' => 'Mereka sekalian'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'i kuntua' berarti Hukum tua / kepala desa.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::WordOrder,
                                'question_text' => "Susun balok kata berikut untuk arti 'saya juga':",
                                'question_data' => [
                                    'words' => [
                                        ['id' => 'W1', 'text' => 'ren'],
                                        ['id' => 'W2', 'text' => "ya'"],
                                        ['id' => 'W3', 'text' => 'kumu'],
                                        ['id' => 'W4', 'text' => 'se'],
                                    ],
                                ],
                                'answer_key' => ['correct_order' => ['W2', 'W1']],
                                'explanation' => "Susunan yang benar untuk 'saya juga' adalah ya' ren.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                ],
            ],
            3 => [
                'title' => 'Salam Harian & Respon Sopan',
                'description' => "Mempelajari salam pagi 'Siambae', salam siang 'Tabea', serta respon sopan 'Oo'' dan 'Tirima kase'.",
                'objective' => 'Pelajar mampu menyapa sesuai waktu dan membalas percakapan dengan santun.',
                'segments' => [
                    [
                        'material_title' => 'Kartu Materi 1: Salam Pagi & Siang',
                        'material_content' => "Gunakan salam sesuai waktu: 'Siambae' untuk pagi hari dan 'Tabea' untuk siang atau tengah hari.",
                        'material_explanation' => "Catatan Baca: 'Tabea' (tabik) adalah salam sopan yang dibalas kembali dengan 'Tabea'.",
                        'vocabularies' => [
                            ['pasan_word' => 'Siambae', 'indonesian_meaning' => 'selamat pagi', 'category' => 'Salam'],
                            ['pasan_word' => 'Tabea', 'indonesian_meaning' => 'selamat siang / tengah hari', 'category' => 'Salam'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'Siambae, i Alek.', 'indonesian_translation' => 'Selamat pagi, si Alek.'],
                            ['pasan_text' => 'Tabea, ses Mari.', 'indonesian_translation' => 'Selamat siang, zus Mari.'],
                        ],
                        'exercise_title' => 'Latihan 1.3A: Salam Pagi & Siang',
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti salam 'Tabea'?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Selamat pagi'],
                                        ['id' => 'B', 'label' => 'Selamat siang / tengah hari'],
                                        ['id' => 'C', 'label' => 'Terima kasih'],
                                        ['id' => 'D', 'label' => 'Ya'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'Tabea' berarti Selamat siang / tengah hari.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => 'Lengkapi sapaan pagi berikut:',
                                'question_data' => [
                                    'template' => '___, i Alek.',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'Siambae'],
                                        ['id' => 'B', 'label' => 'Tabea'],
                                        ['id' => 'C', 'label' => "Ya' ren"],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Salam pagi hari dalam bahasa Ratahan adalah 'Siambae'.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => 'Lengkapi balasan salam tengah hari berikut:',
                                'question_data' => [
                                    'template' => '___, ses Mari. (Selamat siang, zus Mari.)',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'Tabea'],
                                        ['id' => 'B', 'label' => 'Siambae'],
                                        ['id' => 'C', 'label' => "Ya' ren"],
                                        ['id' => 'D', 'label' => 'I kau'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Salam siang 'Tabea' dibalas kembali dengan 'Tabea'.",
                                'in_quiz' => false,
                            ],
                        ],
                    ],
                    [
                        'material_title' => "Kartu Materi 2: Respon Sopan: 'Oo'' & 'Tirima kase'",
                        'material_content' => "Biasakan membalas dengan santun menggunakan 'Oo'' (ya) dan 'Tirima kase' (terima kasih).",
                        'material_explanation' => "Catatan Baca: 'Tirima kase' juga sering disingkat menjadi 'Makase'.",
                        'vocabularies' => [
                            ['pasan_word' => "Oo'", 'indonesian_meaning' => 'ya', 'category' => 'Respon Sopan'],
                            ['pasan_word' => 'Tirima kase', 'indonesian_meaning' => 'terima kasih', 'category' => 'Respon Sopan'],
                        ],
                        'examples' => [
                            ['pasan_text' => "Oo'", 'indonesian_translation' => 'ya'],
                            ['pasan_text' => 'Tirima kase', 'indonesian_translation' => 'terima kasih'],
                        ],
                        'exercise_title' => 'Latihan 1.3B: Respon Sopan',
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => 'Salam yang digunakan untuk menyapa pada pagi hari adalah...',
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Tabea'],
                                        ['id' => 'B', 'label' => 'Siambae'],
                                        ['id' => 'C', 'label' => 'Tirima kase'],
                                        ['id' => 'D', 'label' => "Oo'"],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'Siambae' digunakan untuk menyapa pada pagi hari.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Bagaimana mengucapkan 'terima kasih' dalam bahasa Ratahan?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Siambae'],
                                        ['id' => 'B', 'label' => 'Tabea'],
                                        ['id' => 'C', 'label' => "Oo'"],
                                        ['id' => 'D', 'label' => 'Tirima kase'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'D'],
                                'explanation' => "'Tirima kase' berarti terima kasih.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::Matching,
                                'question_text' => 'Cocokkan salam dan respon sopan:',
                                'question_data' => [
                                    'left_items' => [
                                        ['id' => 'L1', 'text' => 'Siambae'],
                                        ['id' => 'L2', 'text' => 'Tabea'],
                                        ['id' => 'L3', 'text' => "Oo'"],
                                        ['id' => 'L4', 'text' => 'Tirima kase'],
                                    ],
                                    'right_items' => [
                                        ['id' => 'R1', 'text' => 'Terima kasih'],
                                        ['id' => 'R2', 'text' => 'Selamat pagi'],
                                        ['id' => 'R3', 'text' => 'Ya'],
                                        ['id' => 'R4', 'text' => 'Selamat siang'],
                                    ],
                                ],
                                'answer_key' => [
                                    'pairs' => [
                                        'L1' => 'R2',
                                        'L2' => 'R4',
                                        'L3' => 'R3',
                                        'L4' => 'R1',
                                    ],
                                ],
                                'explanation' => "Siambae = Selamat pagi, Tabea = Selamat siang, Oo' = Ya, Tirima kase = Terima kasih.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                ],
            ],
            4 => [
                'title' => 'Tanya Kabar, Keberadaan & Pamit',
                'description' => "Menanyakan kabar ('Kuntan pakura?', 'Mapiho-piho'?'), menanyakan keberadaan ('one'), serta berpamitan ('Men musoma').",
                'objective' => "Pelajar mampu menanyakan kabar, memakai ungkapan 'one' saat bertamu, dan berpamitan dengan 'Men musoma'.",
                'segments' => [
                    [
                        'material_title' => 'Kartu Materi 1: Menanyakan Kabar',
                        'material_content' => 'Dua ungkapan hangat untuk menanyakan kabar keluarga atau kenalan.',
                        'material_explanation' => "Catatan Baca: 'Mapiho-piho'?' berasal dari pengulangan kata 'mapiho'' (baik).",
                        'vocabularies' => [
                            ['pasan_word' => 'Kuntan pakura?', 'indonesian_meaning' => 'apa kabar?', 'category' => 'Tanya Kabar'],
                            ['pasan_word' => "Mapiho-piho'?", 'indonesian_meaning' => 'baik-baik?', 'category' => 'Tanya Kabar'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'Tabea, kuntan pakura?', 'indonesian_translation' => 'Selamat siang, apa kabar?'],
                            ['pasan_text' => "Mapiho-piho'?", 'indonesian_translation' => 'Baik-baik?'],
                        ],
                        'exercise_title' => 'Latihan 1.4A: Menanyakan Kabar',
                        'questions' => [
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti pertanyaan 'Kuntan pakura?'",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Terima kasih'],
                                        ['id' => 'B', 'label' => 'Apa kabar?'],
                                        ['id' => 'C', 'label' => 'Selamat pagi'],
                                        ['id' => 'D', 'label' => 'Baik-baik?'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'Kuntan pakura?' berarti Apa kabar?.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti pertanyaan 'Mapiho-piho'?'",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Apa kabar?'],
                                        ['id' => 'B', 'label' => 'Baik-baik?'],
                                        ['id' => 'C', 'label' => 'Ada?'],
                                        ['id' => 'D', 'label' => 'Sampai ketemu lagi'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'Mapiho-piho'?' berarti Baik-baik?.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::WordOrder,
                                'question_text' => "Susun sapaan siang 'Selamat siang, apa kabar?':",
                                'question_data' => [
                                    'words' => [
                                        ['id' => 'W1', 'text' => 'kuntan pakura?'],
                                        ['id' => 'W2', 'text' => 'Tabea,'],
                                        ['id' => 'W3', 'text' => 'Siambae,'],
                                        ['id' => 'W4', 'text' => "Oo'"],
                                    ],
                                ],
                                'answer_key' => ['correct_order' => ['W2', 'W1']],
                                'explanation' => "Susunan yang benar adalah Tabea, kuntan pakura?.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                    [
                        'material_title' => "Kartu Materi 2: Keberadaan ('one') & Berpamitan",
                        'material_content' => "Kata 'one' (ada) bisa dipakai untuk bertanya ('one?') sekaligus menjawab ('one!'). Akhiri percakapan dengan 'Men musoma'.",
                        'material_explanation' => "Catatan Baca: Intonasi naik saat bertanya 'one?', intonasi tegas saat menjawab 'one!'.",
                        'vocabularies' => [
                            ['pasan_word' => 'one', 'indonesian_meaning' => 'ada', 'category' => 'Keberadaan'],
                            ['pasan_word' => 'Men musoma', 'indonesian_meaning' => 'sampai ketemu lagi / nanti ketemu', 'category' => 'Pamit'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'One? / One!', 'indonesian_translation' => 'Ada? / Ada!'],
                            ['pasan_text' => 'Tirima kase. Men musoma.', 'indonesian_translation' => 'Terima kasih. Sampai ketemu lagi.'],
                        ],
                        'exercise_title' => 'Latihan 1.4B: Keberadaan & Berpamitan',
                        'questions' => [
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi ungkapan untuk bertanya maupun menjawab 'Ada':",
                                'question_data' => [
                                    'template' => '___? / ___! (Ada? / Ada!)',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'One'],
                                        ['id' => 'B', 'label' => "Oo'"],
                                        ['id' => 'C', 'label' => 'Siambae'],
                                        ['id' => 'D', 'label' => 'Tabea'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Kata 'One' dipakai baik untuk bertanya 'One?' maupun menjawab 'One!'.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi jawaban 'Ya, terima kasih' berikut:",
                                'question_data' => [
                                    'template' => '___, tirima kase.',
                                    'choices' => [
                                        ['id' => 'A', 'label' => "Oo'"],
                                        ['id' => 'B', 'label' => 'One'],
                                        ['id' => 'C', 'label' => 'Apa'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "'Ya' dalam bahasa Ratahan adalah Oo'.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi ungkapan berpamitan 'Terima kasih. Sampai ketemu lagi':",
                                'question_data' => [
                                    'template' => 'Tirima kase. ___',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'Men musoma'],
                                        ['id' => 'B', 'label' => 'Siambae'],
                                        ['id' => 'C', 'label' => 'Tabea'],
                                        ['id' => 'D', 'label' => "Mapiho-piho'"],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "'Sampai ketemu lagi' adalah Men musoma.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                ],
            ],
            5 => [
                'title' => 'Kata Tanya & Perkenalan Diri',
                'description' => "Mengenal 4 kata tanya dasar ('isai?', 'apa tii?', 'apa tee?', 'makura?') serta pola kalimat perkenalan diri.",
                'objective' => "Pelajar mampu menanyakan identitas dengan 'Ikau isai?' dan memperkenalkan diri dengan pola 'Ya'' i [Nama]'.",
                'segments' => [
                    [
                        'material_title' => 'Kartu Materi 1: Kata Tanya Dasar',
                        'material_content' => "Kenali 4 kata tanya penting dan bedakan kata tunjuk 'tii' (ini) dengan 'tee' (itu).",
                        'material_explanation' => 'Catatan Baca: Ingat pasangan pendeknya: tii = ini, tee = itu.',
                        'vocabularies' => [
                            ['pasan_word' => 'isai?', 'indonesian_meaning' => 'siapa?', 'category' => 'Kata Tanya'],
                            ['pasan_word' => 'apa tii?', 'indonesian_meaning' => 'apa ini?', 'category' => 'Kata Tanya'],
                            ['pasan_word' => 'apa tee?', 'indonesian_meaning' => 'apa itu?', 'category' => 'Kata Tanya'],
                            ['pasan_word' => 'makura?', 'indonesian_meaning' => 'kenapa? / mengapa?', 'category' => 'Kata Tanya'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'apa tii?', 'indonesian_translation' => 'apa ini?'],
                            ['pasan_text' => 'apa tee?', 'indonesian_translation' => 'apa itu?'],
                        ],
                        'exercise_title' => 'Latihan 1.5A: Kata Tanya Dasar',
                        'questions' => [
                            [
                                'question_type' => QuestionType::Matching,
                                'question_text' => 'Pasangkan kata tanya dengan artinya:',
                                'question_data' => [
                                    'left_items' => [
                                        ['id' => 'L1', 'text' => 'isai?'],
                                        ['id' => 'L2', 'text' => 'apa tii?'],
                                        ['id' => 'L3', 'text' => 'apa tee?'],
                                        ['id' => 'L4', 'text' => 'makura?'],
                                    ],
                                    'right_items' => [
                                        ['id' => 'R1', 'text' => 'Apa itu?'],
                                        ['id' => 'R2', 'text' => 'Kenapa?'],
                                        ['id' => 'R3', 'text' => 'Siapa?'],
                                        ['id' => 'R4', 'text' => 'Apa ini?'],
                                    ],
                                ],
                                'answer_key' => [
                                    'pairs' => [
                                        'L1' => 'R3',
                                        'L2' => 'R4',
                                        'L3' => 'R1',
                                        'L4' => 'R2',
                                    ],
                                ],
                                'explanation' => 'isai? = Siapa?, apa tii? = Apa ini?, apa tee? = Apa itu?, makura? = Kenapa?.',
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Apa arti pertanyaan 'apa tii?'",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Siapa?'],
                                        ['id' => 'B', 'label' => 'Apa ini?'],
                                        ['id' => 'C', 'label' => 'Apa itu?'],
                                        ['id' => 'D', 'label' => 'Kenapa?'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'B'],
                                'explanation' => "'apa tii?' berarti Apa ini?.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi pertanyaan 'Apa itu?' (ingat tee = itu):",
                                'question_data' => [
                                    'template' => 'apa ___?',
                                    'choices' => [
                                        ['id' => 'A', 'label' => 'tee'],
                                        ['id' => 'B', 'label' => 'tii'],
                                        ['id' => 'C', 'label' => 'isai'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "'Apa itu?' dalam bahasa Ratahan adalah apa tee?.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                    [
                        'material_title' => 'Kartu Materi 2: Perkenalan Diri',
                        'material_content' => "Tanyakan nama dengan 'Ikau isai?' dan perkenalkan diri dengan pola 'Ya' i [Nama]'.",
                        'material_explanation' => "Catatan Baca: Jangan lupa kata sandang 'i' di depan nama pribadi: Ya' i Joni.",
                        'vocabularies' => [
                            ['pasan_word' => 'Ikau isai?', 'indonesian_meaning' => 'siapa engkau?', 'category' => 'Perkenalan'],
                            ['pasan_word' => "Ya' i Joni", 'indonesian_meaning' => 'saya Joni', 'category' => 'Perkenalan'],
                        ],
                        'examples' => [
                            ['pasan_text' => 'Ikau isai?', 'indonesian_translation' => 'Siapa engkau?'],
                            ['pasan_text' => "Siambae. Ya' i Joni.", 'indonesian_translation' => 'Selamat pagi. Saya Joni.'],
                        ],
                        'exercise_title' => 'Latihan 1.5B: Perkenalan Diri',
                        'questions' => [
                            [
                                'question_type' => QuestionType::WordOrder,
                                'question_text' => "Susun kalimat perkenalan 'Saya Joni':",
                                'question_data' => [
                                    'words' => [
                                        ['id' => 'W1', 'text' => 'i'],
                                        ['id' => 'W2', 'text' => "Ya'"],
                                        ['id' => 'W3', 'text' => 'Joni'],
                                        ['id' => 'W4', 'text' => 'isai'],
                                    ],
                                ],
                                'answer_key' => ['correct_order' => ['W2', 'W1', 'W3']],
                                'explanation' => "Susunan yang benar adalah Ya' i Joni.",
                                'in_quiz' => false,
                            ],
                            [
                                'question_type' => QuestionType::MultipleChoice,
                                'question_text' => "Bagaimana menanyakan 'Siapa engkau?' dalam bahasa Ratahan?",
                                'question_data' => [
                                    'options' => [
                                        ['id' => 'A', 'label' => 'Ikau isai?'],
                                        ['id' => 'B', 'label' => "Ya' i Joni"],
                                        ['id' => 'C', 'label' => 'Makura?'],
                                        ['id' => 'D', 'label' => 'Kuntan pakura?'],
                                    ],
                                ],
                                'answer_key' => ['correct_option' => 'A'],
                                'explanation' => "'Siapa engkau?' diucapkan Ikau isai?.",
                                'in_quiz' => true,
                            ],
                            [
                                'question_type' => QuestionType::FillBlank,
                                'question_text' => "Lengkapi ungkapan perkenalan 'Selamat pagi. Saya Joni':",
                                'question_data' => [
                                    'template' => 'Siambae. ___',
                                    'choices' => [
                                        ['id' => 'A', 'label' => "Ya' i Joni"],
                                        ['id' => 'B', 'label' => 'Men musoma'],
                                        ['id' => 'C', 'label' => 'Apa tii'],
                                        ['id' => 'D', 'label' => 'Kuntan pakura'],
                                    ],
                                ],
                                'answer_key' => ['correct_choice' => 'A'],
                                'explanation' => "Untuk melengkapi perkenalan 'Saya Joni', gunakan Ya' i Joni.",
                                'in_quiz' => true,
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
