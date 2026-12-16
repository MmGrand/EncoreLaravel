<?php

namespace Tests\Unit;

use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Services\QuizAttemptEvaluator;
use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class QuizAttemptEvaluatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $app = new Container;
        $app->instance('translator', new Translator(new ArrayLoader, 'en'));
        $app->singleton('validator', fn (Container $app) => new Factory($app->make('translator'), $app));
        Facade::setFacadeApplication($app);
    }

    protected function tearDown(): void
    {
        Facade::setFacadeApplication(null);

        parent::tearDown();
    }

    public function test_it_scores_answers_in_quiz_order_and_accepts_timeouts(): void
    {
        $quiz = $this->quiz([
            $this->question(11, [
                $this->option(101, true),
                $this->option(102, false),
            ]),
            $this->question(12, [
                $this->option(201, false),
                $this->option(202, true),
            ]),
            $this->question(13, [
                $this->option(301, true),
                $this->option(302, false),
            ]),
        ]);

        $result = (new QuizAttemptEvaluator)->evaluate($quiz, [
            ['question_id' => 12, 'option_id' => 201],
            ['question_id' => 11, 'option_id' => 101],
            ['question_id' => 13, 'option_id' => null],
        ]);

        self::assertSame([
            'score' => 1,
            'total' => 3,
            'details' => [
                ['question_id' => 11, 'correct_option_id' => 101, 'chosen_option_id' => 101, 'is_correct' => true],
                ['question_id' => 12, 'correct_option_id' => 202, 'chosen_option_id' => 201, 'is_correct' => false],
                ['question_id' => 13, 'correct_option_id' => 301, 'chosen_option_id' => null, 'is_correct' => false],
            ],
        ], $result);
    }

    public function test_it_rejects_an_incomplete_attempt(): void
    {
        $quiz = $this->quiz([
            $this->question(11, [$this->option(101, true)]),
            $this->question(12, [$this->option(201, true)]),
        ]);

        $this->expectException(ValidationException::class);

        (new QuizAttemptEvaluator)->evaluate($quiz, [
            ['question_id' => 11, 'option_id' => 101],
        ]);
    }

    public function test_it_rejects_duplicate_answers_for_a_question(): void
    {
        $quiz = $this->quiz([
            $this->question(11, [$this->option(101, true)]),
        ]);

        $this->expectException(ValidationException::class);

        (new QuizAttemptEvaluator)->evaluate($quiz, [
            ['question_id' => 11, 'option_id' => 101],
            ['question_id' => 11, 'option_id' => null],
        ]);
    }

    public function test_it_rejects_an_option_that_belongs_to_another_question(): void
    {
        $quiz = $this->quiz([
            $this->question(11, [$this->option(101, true)]),
            $this->question(12, [$this->option(201, true)]),
        ]);

        try {
            (new QuizAttemptEvaluator)->evaluate($quiz, [
                ['question_id' => 11, 'option_id' => 101],
                ['question_id' => 12, 'option_id' => 101],
            ]);
            self::fail('Expected an option ownership validation error.');
        } catch (ValidationException $exception) {
            self::assertSame(
                ['answers.1.option_id' => ['Вариант ответа не принадлежит вопросу.']],
                $exception->errors(),
            );
        }
    }

    #[TestWith(['  ЕЛКА - «ГРУППА» ', true])]
    #[TestWith(['Ёлка   —  "Группа"', true])]
    #[TestWith(['Ёклы', false])]
    #[TestWith(['Ель', false])]
    #[TestWith(['Ёлки', true])]
    #[TestWith(['Florest', true])]
    #[TestWith(['Fores', true])]
    #[TestWith(['Forets', true])]
    #[TestWith(['eyruthmics', true])]
    #[TestWith(['exruthmics', false])]
    #[TestWith(['Farest', true])]
    #[TestWith(['Forast', false])]
    #[TestWith(['forest band', false])]
    #[TestWith(['', false])]
    #[TestWith([null, false])]
    public function test_text_matching_normalizes_and_allows_one_typo_with_exclusions_first(?string $input, bool $correct): void
    {
        $question = $this->question(11, []);
        $question->text_answer = [
            'artist' => 'Ёлка—"Группа"',
            'song_title' => 'Песня',
            'alternatives' => ['Ёлки', 'Forest', 'Forast', 'Eurythmics'],
            'excluded' => ['FORAST'],
        ];

        self::assertSame($correct, (new QuizAttemptEvaluator)->evaluateQuestion($question, $input)['is_correct']);
    }

    #[TestWith(['Katy Perry', [], true])]
    #[TestWith(['  Juice j  ', [], true])]
    #[TestWith(['Katy Perry, Juice J', [], true])]
    #[TestWith(['Katy', [], false])]
    #[TestWith(['Juice j', ['JUICE J'], false])]
    #[TestWith(['Katy Perry', ['Juice J'], true])]
    public function test_text_matching_accepts_an_individual_credited_artist(string $input, array $excluded, bool $correct): void
    {
        $question = $this->question(11, []);
        $question->text_answer = [
            'artist' => 'Katy Perry, Juice J',
            'song_title' => 'Dark Horse',
            'alternatives' => [],
            'excluded' => $excluded,
        ];

        self::assertSame($correct, (new QuizAttemptEvaluator)->evaluateQuestion($question, $input)['is_correct']);
    }

    #[TestWith(['a-ha', 'aha', true])]
    #[TestWith(['a-ha', 'A ‑ HA', true])]
    #[TestWith(['a-ha', 'AHA!', true])]
    #[TestWith(['a-ha', 'ana', false])]
    #[TestWith(['AC/DC', 'acdc', true])]
    #[TestWith(['AC/DC', 'AC', false])]
    #[TestWith(['R.E.M.', 'Rem', true])]
    #[TestWith(['Guns N’ Roses', 'guns n roses', true])]
    #[TestWith(['The Beatles', 'TheBeatles', true])]
    #[TestWith(['Panic! At the Disco', 'Panic at the Disco', true])]
    #[TestWith(['Beyoncé', 'Beyonce', true])]
    #[TestWith(['Beyoncé', "Beyonce\u{0301}", true])]
    #[TestWith(['MØ', 'MO', true])]
    #[TestWith(['Ёлка', 'Елка', true])]
    #[TestWith(['Мэй', 'Мэи', false])]
    #[TestWith(['U2', 'ｕ２', true])]
    #[TestWith(['Maroon 5', 'Maroon 6', false])]
    #[TestWith(['Maroon 5', 'Maroon', false])]
    #[TestWith(['Maroon 5', 'Maron 5', true])]
    #[TestWith(['50 Cent', '05 Cent', false])]
    #[TestWith(['Florence + the Machine', 'Florence the Machine', false])]
    #[TestWith(['!!!', '!!!', true])]
    #[TestWith(['!!!', '...', false])]
    public function test_artist_matching_ignores_formatting_but_preserves_meaningful_characters(string $artist, string $input, bool $correct): void
    {
        $question = $this->question(11, []);
        $question->text_answer = ['artist' => $artist];

        self::assertSame($correct, (new QuizAttemptEvaluator)->evaluateQuestion($question, $input)['is_correct']);
    }

    public function test_a_formatted_exclusion_overrides_an_explicit_alias(): void
    {
        $question = $this->question(11, []);
        $question->text_answer = ['artist' => 'Тест', 'alternatives' => ['a-ha'], 'excluded' => ['«A—HÁ»']];

        self::assertFalse((new QuizAttemptEvaluator)->evaluateQuestion($question, 'aha')['is_correct']);
    }

    public function test_author_exclusions_and_custom_answers_override_provider_credits(): void
    {
        $question = $this->question(11, []);
        $question->deezer_track = ['artist' => 'Disco Lines', 'artists' => ['Disco Lines', 'Tinashe']];
        $evaluator = new QuizAttemptEvaluator;
        $question->text_answer = ['artist' => 'Disco Lines', 'excluded' => ['Tinashe']];
        self::assertFalse($evaluator->evaluateQuestion($question, 'Tinashe')['is_correct']);
        self::assertSame('Disco Lines', $evaluator->evaluateQuestion($question, 'Disco Lines')['correct_artist']);

        $question->text_answer = ['artist' => 'Кавер'];
        self::assertFalse($evaluator->evaluateQuestion($question, 'Tinashe')['is_correct']);
        self::assertTrue($evaluator->evaluateQuestion($question, 'Кавер')['is_correct']);
    }

    #[TestWith(['Earth, Wind & Fire', 'Earth, Wind & Fire', 'earth wind & fire', true])]
    #[TestWith(['Earth, Wind & Fire', 'Earth, Wind & Fire', 'Earth', false])]
    #[TestWith(['Earth, Wind & Fire', 'Earth, Wind & Fire', 'Wind & Fire', false])]
    #[TestWith(['Katy Perry', 'Katy Perry, Juice J', 'Juice J', true])]
    public function test_deezer_artist_name_is_compared_as_one_name_unless_the_author_changes_it(
        string $providerArtist, string $artist, string $input, bool $correct,
    ): void {
        $question = $this->question(11, []);
        $question->text_answer = ['artist' => $artist];
        $question->deezer_track = ['artist' => $providerArtist];

        self::assertSame($correct, (new QuizAttemptEvaluator)->evaluateQuestion($question, $input)['is_correct']);
    }

    /**
     * @param  list<Question>  $questions
     */
    private function quiz(array $questions): Quiz
    {
        $quiz = new Quiz;
        $quiz->setRelation('questions', new Collection($questions));

        return $quiz;
    }

    /**
     * @param  list<Option>  $options
     */
    private function question(int $id, array $options): Question
    {
        $question = new Question;
        $question->setAttribute('id', $id);
        $question->setRelation('options', new Collection($options));

        return $question;
    }

    private function option(int $id, bool $isCorrect): Option
    {
        $option = new Option;
        $option->setAttribute('id', $id);
        $option->setAttribute('is_correct', $isCorrect);

        return $option;
    }
}
