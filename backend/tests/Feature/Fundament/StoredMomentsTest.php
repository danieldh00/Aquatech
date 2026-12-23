<?php

namespace Tests\Feature\Fundament;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A stored moment is the real moment, whatever the time zone of the database server (Melding: TAK-0414): the database
 * of apps01 runs on Europe/Amsterdam, the one of the VPS and CI on UTC. PostgreSQL itself is asked for the moment
 * (seconds since 1970), so a write and a read that are wrong in the same way do not hide each other.
 */
final class StoredMomentsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, string}> database time zone, moment in UTC
     */
    public static function moments(): iterable
    {
        foreach (['Europe/Amsterdam', 'UTC'] as $zone) {
            yield "winter, database on {$zone}" => [$zone, '2026-12-23 10:40:18'];
            yield "summer, database on {$zone}" => [$zone, '2026-07-01 22:30:00'];
            // 02:30 exists twice in the night the clock goes back; without an offset PostgreSQL has to guess.
            yield "first 02:30 of the autumn change, database on {$zone}" => [$zone, '2026-10-25 00:30:00'];
            yield "second 02:30 of the autumn change, database on {$zone}" => [$zone, '2026-10-25 01:30:00'];
        }
    }

    #[DataProvider('moments')]
    public function test_created_at_is_the_moment_of_saving(string $zone, string $utc): void
    {
        DB::statement("set time zone '{$zone}'");
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));

        $user = User::factory()->create();

        $this->assertSame(now()->getTimestamp(), $this->stored('created_at', $user->id));
        $this->assertSame(now()->getTimestamp(), $user->refresh()->created_at?->getTimestamp());
    }

    #[DataProvider('moments')]
    public function test_a_moment_in_dutch_time_is_stored_and_found_as_the_same_moment(string $zone, string $utc): void
    {
        DB::statement("set time zone '{$zone}'");
        $moment = CarbonImmutable::parse($utc, 'UTC')->setTimezone('Europe/Amsterdam');

        $user = User::factory()->create();
        $user->forceFill(['created_at' => $moment])->save();
        DB::table('users')->where('id', $user->id)->update(['updated_at' => $moment]);

        $this->assertSame($moment->getTimestamp(), $this->stored('created_at', $user->id));
        $this->assertSame($moment->getTimestamp(), $this->stored('updated_at', $user->id));
        $this->assertSame(1, User::query()->where('created_at', $moment)->where('created_at', $moment->utc())->count());
        $this->assertSame(0, User::query()->where('created_at', '<', $moment)->count());
    }

    #[DataProvider('moments')]
    public function test_a_date_column_keeps_the_day_as_written(string $zone, string $utc): void
    {
        DB::statement("set time zone '{$zone}'");
        DB::statement('create temporary table stored_days (id int, day date)');
        $day = CarbonImmutable::parse($utc, 'UTC')->setTimezone('Europe/Amsterdam')->startOfDay();
        $model = new class extends Model
        {
            protected $table = 'stored_days';

            public $timestamps = false;

            protected $casts = ['day' => 'immutable_date'];
        };

        $model->forceFill(['id' => 1, 'day' => $day])->save();

        $this->assertSame($day->format('Y-m-d'), DB::table('stored_days')->value('day'));
        $this->assertSame(1, DB::table('stored_days')->where('day', $day)->count());
        $read = $model->newQuery()->firstOrFail()->getAttribute('day');
        $this->assertInstanceOf(CarbonImmutable::class, $read);
        $this->assertSame($day->format('Y-m-d'), $read->format('Y-m-d'));
    }

    public function test_the_database_session_runs_on_utc(): void
    {
        $this->assertSame('UTC', DB::scalar('show time zone'));
    }

    /** @param 'created_at'|'updated_at' $column */
    private function stored(string $column, string $id): int
    {
        $moment = DB::scalar("select extract(epoch from {$column})::bigint from users where id = ?", [$id]);
        $this->assertIsInt($moment);

        return $moment;
    }
}
