<?php

namespace App\Http\Requests;

use App\Models\Exam;
use App\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ClientExamPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'contract_version' => ['required', 'in:alignex.exam-package.v1'],
            'package_id' => ['required', 'string', 'max:100'],
            'revision' => ['required', 'integer', 'min:1'],
            'package_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'exam' => ['required', 'array'],
            'exam.external_id' => ['required', 'string', 'max:100'],
            'exam.title' => ['required', 'string', 'max:255'],
            'exam.category' => ['required', 'string', 'in:'.implode(',', Exam::CATEGORIES)],
            'exam.delivery_mode' => ['required', 'in:online'],
            'exam.starts_at' => ['required', 'date'],
            'exam.ends_at' => ['required', 'date', 'after:exam.starts_at'],
            'exam.duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'exam.attempt_limit' => ['required', 'integer', 'in:1'],
            'exam.pass_mark' => ['required', 'numeric', 'min:0', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'exam.timezone' => ['nullable', 'timezone'],
            'candidates' => ['required', 'array', 'min:1', 'max:1000'],
            'candidates.*' => ['required', 'array'],
            'candidates.*.external_id' => ['required', 'string', 'max:100'],
            'candidates.*.candidate_number' => ['required', 'string', 'max:100'],
            'candidates.*.first_name' => ['required', 'string', 'max:100'],
            'candidates.*.last_name' => ['required', 'string', 'max:100'],
            'candidates.*.email' => ['nullable', 'email', 'max:255'],
            'candidates.*.phone' => ['nullable', 'string', 'max:30'],
            'candidates.*.paper' => ['required', 'array', 'min:1'],
            'candidates.*.paper.*' => ['required', 'array'],
            'candidates.*.paper.*.question_external_id' => ['required', 'string', 'max:100'],
            'candidates.*.paper.*.question_order' => ['required', 'integer', 'min:1'],
            'candidates.*.paper.*.option_order' => ['sometimes', 'array', 'max:26'],
            'candidates.*.paper.*.option_order.*' => ['required', 'string', 'max:100'],
            'questions' => ['required', 'array', 'min:1', 'max:500'],
            'questions.*' => ['required', 'array'],
            'questions.*.external_id' => ['required', 'string', 'max:100'],
            'questions.*.question_type' => ['required', 'string', 'in:'.implode(',', [
                Question::TYPE_SINGLE_CHOICE,
                Question::TYPE_MULTIPLE_CHOICE,
                Question::TYPE_TRUE_FALSE,
            ])],
            'questions.*.prompt' => ['required', 'string'],
            'questions.*.marks' => ['required', 'numeric', 'min:0', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'questions.*.options' => ['sometimes', 'array', 'max:26'],
            'questions.*.options.*' => ['required', 'array'],
            'questions.*.options.*.external_id' => ['required', 'string', 'max:100'],
            'questions.*.options.*.text' => ['required', 'string'],
            'questions.*.options.*.is_correct' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $allowedKeys = ['contract_version', 'package_id', 'revision', 'package_hash', 'exam', 'candidates', 'questions'];
                foreach (array_diff(array_keys($this->all()), $allowedKeys) as $key) {
                    $validator->errors()->add($key, 'This field is not supported by this package contract.');
                }
                foreach (array_diff(array_keys((array) $this->input('exam')), [
                    'external_id', 'title', 'category', 'delivery_mode', 'starts_at', 'ends_at',
                    'duration_minutes', 'attempt_limit', 'pass_mark', 'timezone',
                ]) as $key) {
                    $validator->errors()->add("exam.$key", 'This field is not supported by this package contract.');
                }
                foreach ((array) $this->input('candidates') as $index => $candidate) {
                    foreach (array_diff(array_keys((array) $candidate), [
                        'external_id', 'candidate_number', 'first_name', 'last_name', 'email', 'phone', 'paper',
                    ]) as $key) {
                        $validator->errors()->add("candidates.$index.$key", 'This field is not supported by this package contract.');
                    }
                    foreach ((array) data_get($candidate, 'paper', []) as $paperIndex => $paperQuestion) {
                        foreach (array_diff(array_keys((array) $paperQuestion), [
                            'question_external_id', 'question_order', 'option_order',
                        ]) as $key) {
                            $validator->errors()->add("candidates.$index.paper.$paperIndex.$key", 'This field is not supported by this package contract.');
                        }
                    }
                }
                foreach ((array) $this->input('questions') as $index => $question) {
                    foreach (array_diff(array_keys((array) $question), [
                        'external_id', 'question_type', 'prompt', 'marks', 'options',
                    ]) as $key) {
                        $validator->errors()->add("questions.$index.$key", 'This field is not supported by this package contract.');
                    }
                    foreach ((array) data_get($question, 'options', []) as $optionIndex => $option) {
                        foreach (array_diff(array_keys((array) $option), ['external_id', 'text', 'is_correct']) as $key) {
                            $validator->errors()->add("questions.$index.options.$optionIndex.$key", 'This field is not supported by this package contract.');
                        }
                    }
                }

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $questions = collect($this->input('questions'))->keyBy('external_id');
                if ($questions->count() !== count($this->input('questions'))) {
                    $validator->errors()->add('questions', 'Question external IDs must be unique within the package.');
                }

                foreach ($questions as $question) {
                    $options = collect($question['options'] ?? []);
                    if ($options->pluck('external_id')->unique()->count() !== $options->count()) {
                        $validator->errors()->add('questions', 'Option external IDs must be unique within each question.');
                    }

                    $type = $question['question_type'];
                    $correctCount = $options->where('is_correct', true)->count();
                    if (in_array($type, [Question::TYPE_SINGLE_CHOICE, Question::TYPE_TRUE_FALSE], true)
                        && ($options->count() < 2 || $correctCount !== 1)) {
                        $validator->errors()->add('questions', 'Single-choice and true/false questions need at least two options and exactly one correct option.');
                    }
                    if ($type === Question::TYPE_MULTIPLE_CHOICE && ($options->count() < 2 || $correctCount < 1)) {
                        $validator->errors()->add('questions', 'Multiple-choice questions need at least two options and one correct option.');
                    }
                }

                $candidateIds = collect($this->input('candidates'))->pluck('external_id');
                if ($candidateIds->unique()->count() !== $candidateIds->count()) {
                    $validator->errors()->add('candidates', 'Candidate external IDs must be unique within the package.');
                }

                foreach ($this->input('candidates') as $candidateIndex => $candidate) {
                    $paper = collect($candidate['paper']);
                    $questionIds = $paper->pluck('question_external_id');
                    $orders = $paper->pluck('question_order');
                    if ($questionIds->unique()->count() !== $questionIds->count()
                        || $orders->unique()->count() !== $orders->count()) {
                        $validator->errors()->add("candidates.$candidateIndex.paper", 'Each paper must have unique question IDs and order numbers.');
                    }

                    foreach ($paper as $paperQuestion) {
                        $question = $questions->get($paperQuestion['question_external_id']);
                        if (! $question) {
                            $validator->errors()->add("candidates.$candidateIndex.paper", 'Every paper question must reference a question in the package.');
                            continue;
                        }

                        $expectedOptions = collect($question['options'] ?? [])->pluck('external_id')->sort()->values();
                        $actualOptions = collect($paperQuestion['option_order'] ?? [])->sort()->values();
                        if ($expectedOptions->isNotEmpty() && $expectedOptions->all() !== $actualOptions->all()) {
                            $validator->errors()->add("candidates.$candidateIndex.paper", 'Option order must include every option for its question exactly once.');
                        }
                    }

                    $paperMarks = $paper->sum(
                        fn (array $paperQuestion): float => (float) data_get(
                            $questions->get($paperQuestion['question_external_id']),
                            'marks',
                            0,
                        ),
                    );
                    if ((float) $this->input('exam.pass_mark') > $paperMarks) {
                        $validator->errors()->add("candidates.$candidateIndex.paper", 'The exam pass mark cannot exceed this candidate paper total.');
                    }
                }
            },
        ];
    }
}
