<?php

namespace App\Modules\Feedback;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class FeedbackQuestions
{
    public function form(): array
    {
        $questions = config('feedback.questions');

        return [
            'questions_version' => $questions === [] ? null : hash('sha256', json_encode($questions, JSON_THROW_ON_ERROR)),
            'questions' => array_values($questions),
        ];
    }

    public function answers(array $input, string $language): array
    {
        $form = $this->form();
        $questions = $form['questions'];
        $ids = array_column($questions, 'id');
        $rules = [
            'questions_version' => $questions === [] ? ['prohibited'] : ['required', Rule::in([$form['questions_version']])],
            'answers' => $questions === [] ? ['prohibited'] : ['sometimes', 'array:'.implode(',', $ids)],
        ];
        foreach ($questions as $question) {
            $rules['answers.'.$question['id']] = [
                $question['required'] ? 'required' : 'nullable',
                'string',
                Rule::in(array_keys($question['options'])),
            ];
        }

        $validated = Validator::make($input, $rules, [
            'questions_version.required' => 'The feedback form changed. Refresh it before submitting.',
            'questions_version.in' => 'The feedback form changed. Refresh it before submitting.',
        ])->validate();

        $answers = [];
        foreach ($questions as $question) {
            $choice = $validated['answers'][$question['id']] ?? null;
            if ($choice !== null) {
                $answers[] = [
                    'id' => $question['id'],
                    'question' => $question['label'][$language],
                    'answer' => $question['options'][$choice][$language],
                    'choice' => $choice,
                ];
            }
        }

        return $answers;
    }
}
