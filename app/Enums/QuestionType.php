<?php

namespace App\Enums;

enum QuestionType: string
{
    case MultipleChoice = 'multiple_choice';
    case WordOrder = 'word_order';
    case Matching = 'matching';
    case FillBlank = 'fill_blank';
}
