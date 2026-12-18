<?php

namespace Tests\Unit;

use App\Services\QuickAddParser;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Add a task's words: what it reads, and the everyday words it must leave alone. Typed on Friday 18 Dec 2026, 3 pm. */
class QuickAddParserTest extends TestCase
{
    public static function phrases(): array
    {
        // text => [title, due ("Fri 18 Dec 23:59" or null), hours, waiting for]
        return [
            'a pencil grade' => ['Buy 2H pencils', ['Buy 2H pencils', null, null, null]],
            'hours' => ['Essay 3h fri', ['Essay', 'Fri 18 Dec 23:59', 3.0, null]],
            'metres' => ['Run 400m', ['Run 400m', null, null, null]],
            'minutes' => ['Read 45m', ['Read', null, 0.75, null]],
            'hours and minutes' => ['Study 1h 30m', ['Study', null, 1.5, null]],
            'a test called SAT' => ['SAT practice', ['SAT practice', null, null, null]],
            'a name' => ['Meet Sun Li', ['Meet Sun Li', null, null, null]],
            'a weekday' => ['Call mum sun', ['Call mum', 'Sun 20 Dec 23:59', null, null]],
            'a weekday in capitals' => ['Quiz FRIDAY', ['Quiz', 'Fri 18 Dec 23:59', null, null]],
            'a waiting room' => ['Buy waiting room magazines', ['Buy waiting room magazines', null, null, null]],
            'waiting on a name' => ['Report waiting Dr Lim', ['Report', null, null, 'Dr Lim']],
            'month first' => ['Essay dec 20', ['Essay', 'Sun 20 Dec 23:59', null, null]],
            'month first, 3rd' => ['Essay march 3rd 2h', ['Essay', 'Wed 03 Mar 23:59', 2.0, null]],
            'day first' => ['Pay 20/12', ['Pay', 'Sun 20 Dec 23:59', null, null]],
            'a half' => ['Finish 1/2 of worksheet', ['Finish 1/2 of worksheet', null, null, null]],
            'next, with a comma' => ['Essay next fri, 3h', ['Essay', 'Fri 25 Dec 23:59', 3.0, null]],
            'today at a time gone by' => ['Meeting fri 9am', ['Meeting', 'Fri 25 Dec 09:00', null, null]],
            'today, no time' => ['Essay fri', ['Essay', 'Fri 18 Dec 23:59', null, null]],
            'by' => ['Pay rent by fri', ['Pay rent', 'Fri 18 Dec 23:59', null, null]],
            'due' => ['Hand in due 20 dec', ['Hand in', 'Sun 20 Dec 23:59', null, null]],
            'every, at a time gone by' => ['Gym every fri 9am', ['Gym', 'Fri 25 Dec 09:00', null, null]],
        ];
    }

    #[DataProvider('phrases')]
    public function test_it_reads_what_it_should_and_leaves_the_rest(string $text, array $expected): void
    {
        $r = (new QuickAddParser)->parse($text, CarbonImmutable::parse('2026-12-18 15:00', 'Asia/Kuala_Lumpur'));

        $this->assertSame($expected, [$r['title'], $r['due']?->format('D d M H:i'), $r['hours'], $r['waiting']]);
    }

    public function test_project_names_in_any_alphabet_and_by_their_initials(): void
    {
        $now = CarbonImmutable::parse('2026-12-18 15:00', 'Asia/Kuala_Lumpur');
        $projects = [1 => 'Final Year Project', 2 => 'مشروع التخرج'];

        $this->assertSame(1, (new QuickAddParser)->parse('Chapter 2 #fyp', $now, $projects)['projectId']);
        $this->assertSame(2, (new QuickAddParser)->parse('Chapter 2 #مشروع', $now, $projects)['projectId']);
    }

    public function test_an_event_on_todays_weekday_at_a_time_gone_by_is_next_weeks(): void
    {
        $e = (new QuickAddParser)->parseEvent('Quiz fri 9-10am', CarbonImmutable::parse('2026-12-18 15:00', 'Asia/Kuala_Lumpur'));

        $this->assertSame(['Quiz', '2026-12-25', '09:00', '10:00'], [$e['title'], $e['date'], $e['start'], $e['end']]);
    }
}
