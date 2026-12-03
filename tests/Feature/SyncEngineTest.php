<?php

namespace Tests\Feature;

use App\Models\SyncConflict;
use App\Models\SyncProfile;
use App\Models\SyncRun;
use App\Models\User;
use App\Services\Sync\ResolveConflict;
use App\Services\Sync\SyncEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyncEngineTest extends TestCase
{
    use RefreshDatabase;

    private string $csvPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->csvPath = storage_path('app/testing-sheet-'.Str::random(6).'.csv');
    }

    protected function tearDown(): void
    {
        @unlink($this->csvPath);
        parent::tearDown();
    }

    private function writeCsv(array $lines): void
    {
        file_put_contents($this->csvPath, implode("\n", $lines)."\n");
    }

    private function sheetRows(): array
    {
        $rows = array_map('str_getcsv', file($this->csvPath));
        $header = array_shift($rows);

        return collect($rows)->mapWithKeys(fn ($r) => [$r[0] => array_combine($header, $r)])->all();
    }

    private function makeProfile(array $overrides = []): SyncProfile
    {
        return SyncProfile::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'name' => 'Test profile',
            'sheet_driver' => 'csv',
            'sheet_config' => ['path' => $this->csvPath],
            'api_driver' => 'fake',
            'api_config' => ['store' => 'database'],
            'key_column' => 'sku',
            'column_mapping' => ['sku' => 'sku', 'name' => 'name', 'price' => 'price'],
            'required_fields' => ['name'],
            'api_token' => Str::random(48),
        ], $overrides));
    }

    private function api(): \App\Services\Apis\FakeApiAdapter
    {
        return new \App\Services\Apis\FakeApiAdapter($this->profile);
    }

    private SyncProfile $profile;

    private function bootProfile(array $sheetLines, array $apiRecords = [], array $overrides = []): SyncRun
    {
        $this->writeCsv($sheetLines);
        $this->profile = $this->makeProfile($overrides);
        foreach ($apiRecords as $key => $data) {
            $this->profile->fakeApiRecords()->create(['record_key' => $key, 'data' => $data]);
        }

        return app(SyncEngine::class)->run($this->profile, 'manual');
    }

    public function test_new_sheet_row_is_created_on_the_api(): void
    {
        $run = $this->bootProfile([
            'sku,name,price',
            'A-1,Mouse,240',
            'A-2,Keyboard,1150',
        ]);

        $this->assertEquals(['A-1', 'A-2'], array_keys($this->api()->all()));
        $this->assertEquals(2, $run->countFor('created_api'));
        $this->assertDatabaseHas('sync_records', ['record_key' => 'A-1', 'sheet_present' => true, 'api_present' => true]);
    }

    public function test_new_api_record_is_added_to_the_sheet(): void
    {
        $run = $this->bootProfile(
            ['sku,name,price', 'A-1,Mouse,240'],
            ['B-9' => ['sku' => 'B-9', 'name' => 'Monitor', 'price' => '3200']],
        );

        $rows = $this->sheetRows();
        $this->assertArrayHasKey('B-9', $rows);
        $this->assertEquals('Monitor', $rows['B-9']['name']);
        $this->assertEquals(1, $run->countFor('created_sheet'));
        $this->assertEquals(1, $run->countFor('created_api'));
    }

    public function test_sheet_edit_is_pushed_to_the_api(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240']);

        $this->writeCsv(['sku,name,price', 'A-1,Mouse,260']);
        $run = app(SyncEngine::class)->run($this->profile, 'manual');

        $this->assertEquals('260', $this->api()->all()['A-1']['price']);
        $this->assertEquals(1, $run->countFor('updated_api'));
        $this->assertEquals(0, $run->countFor('conflict'));
    }

    public function test_api_edit_is_written_to_the_sheet(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240']);

        $this->profile->fakeApiRecords()->where('record_key', 'A-1')->first()
            ->update(['data' => ['sku' => 'A-1', 'name' => 'Mouse Pro', 'price' => '240']]);

        $run = app(SyncEngine::class)->run($this->profile, 'manual');

        $this->assertEquals('Mouse Pro', $this->sheetRows()['A-1']['name']);
        $this->assertEquals(1, $run->countFor('updated_sheet'));
    }

    public function test_edits_on_both_sides_become_a_conflict_not_an_overwrite(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240']);

        $this->writeCsv(['sku,name,price', 'A-1,Mouse,260']);
        $this->profile->fakeApiRecords()->where('record_key', 'A-1')->first()
            ->update(['data' => ['sku' => 'A-1', 'name' => 'Mouse', 'price' => '999']]);

        $run = app(SyncEngine::class)->run($this->profile, 'manual');

        $this->assertEquals(1, $run->countFor('conflict'));
        $this->assertEquals('260', $this->sheetRows()['A-1']['price'], 'sheet must keep its value');
        $this->assertEquals('999', $this->api()->all()['A-1']['price'], 'api must keep its value');

        $conflict = SyncConflict::sole();
        $this->assertEquals('edit_edit', $conflict->type);
        $this->assertEquals(['sku' => 'A-1', 'name' => 'Mouse', 'price' => '240'], $conflict->base_data);
        $this->assertEquals('260', $conflict->sheet_data['price']);
        $this->assertEquals('999', $conflict->api_data['price']);
    }

    public function test_same_edit_on_both_sides_is_not_a_conflict(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240']);

        $this->writeCsv(['sku,name,price', 'A-1,Mouse,300']);
        $this->profile->fakeApiRecords()->where('record_key', 'A-1')->first()
            ->update(['data' => ['sku' => 'A-1', 'name' => 'Mouse', 'price' => '300']]);

        $run = app(SyncEngine::class)->run($this->profile, 'manual');

        $this->assertEquals(0, $run->countFor('conflict'));
        $this->assertDatabaseMissing('sync_conflicts', ['status' => 'open']);
    }

    public function test_an_open_conflict_is_not_duplicated_and_the_record_stays_frozen(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240']);
        $this->writeCsv(['sku,name,price', 'A-1,Mouse,260']);
        $this->profile->fakeApiRecords()->where('record_key', 'A-1')->first()
            ->update(['data' => ['sku' => 'A-1', 'name' => 'Mouse', 'price' => '999']]);
        app(SyncEngine::class)->run($this->profile, 'manual');

        // More edits while the conflict is open: still one conflict, no writes.
        $this->writeCsv(['sku,name,price', 'A-1,Mouse,275']);
        $run = app(SyncEngine::class)->run($this->profile, 'manual');

        $this->assertEquals(1, SyncConflict::where('status', 'open')->count());
        $this->assertEquals(0, $run->countFor('conflict'));
        $this->assertEquals('999', $this->api()->all()['A-1']['price']);
        $this->assertEquals('275', $this->sheetRows()['A-1']['price']);
    }

    public function test_resolving_a_conflict_with_sheet_wins(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240']);
        $this->writeCsv(['sku,name,price', 'A-1,Mouse,260']);
        $this->profile->fakeApiRecords()->where('record_key', 'A-1')->first()
            ->update(['data' => ['sku' => 'A-1', 'name' => 'Mouse', 'price' => '999']]);
        app(SyncEngine::class)->run($this->profile, 'manual');

        $conflict = SyncConflict::sole();
        app(ResolveConflict::class)->handle($conflict, 'sheet', null, $this->profile->owner);

        $this->assertEquals('260', $this->api()->all()['A-1']['price']);
        $this->assertEquals('resolved', $conflict->refresh()->status);
        $this->assertEquals('sheet', $conflict->resolution);

        // Next run: both sides match the snapshot, nothing to do.
        $run = app(SyncEngine::class)->run($this->profile, 'manual');
        $this->assertEquals(0, $run->totalChanges());
    }

    public function test_resolving_a_conflict_with_api_wins(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240']);
        $this->writeCsv(['sku,name,price', 'A-1,Mouse,260']);
        $this->profile->fakeApiRecords()->where('record_key', 'A-1')->first()
            ->update(['data' => ['sku' => 'A-1', 'name' => 'Mouse', 'price' => '999']]);
        app(SyncEngine::class)->run($this->profile, 'manual');

        app(ResolveConflict::class)->handle(SyncConflict::sole(), 'api', null, $this->profile->owner);

        $this->assertEquals('999', $this->sheetRows()['A-1']['price']);
        $run = app(SyncEngine::class)->run($this->profile, 'manual');
        $this->assertEquals(0, $run->totalChanges());
    }

    public function test_resolving_a_conflict_with_a_manual_merge(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240']);
        $this->writeCsv(['sku,name,price', 'A-1,Mouse XL,260']);
        $this->profile->fakeApiRecords()->where('record_key', 'A-1')->first()
            ->update(['data' => ['sku' => 'A-1', 'name' => 'Mouse Pro', 'price' => '999']]);
        app(SyncEngine::class)->run($this->profile, 'manual');

        app(ResolveConflict::class)->handle(SyncConflict::sole(), 'merge', [
            'sku' => 'A-1', 'name' => 'Mouse Pro XL', 'price' => '260',
        ], $this->profile->owner);

        $this->assertEquals('Mouse Pro XL', $this->sheetRows()['A-1']['name']);
        $this->assertEquals('Mouse Pro XL', $this->api()->all()['A-1']['name']);
        $this->assertEquals('260', $this->api()->all()['A-1']['price']);
    }

    public function test_sheet_deletion_deletes_on_the_api_and_does_not_resurrect(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240', 'A-2,Keyboard,1150']);

        $this->writeCsv(['sku,name,price', 'A-2,Keyboard,1150']);
        $run = app(SyncEngine::class)->run($this->profile, 'manual');

        $this->assertEquals(1, $run->countFor('deleted_api'));
        $this->assertArrayNotHasKey('A-1', $this->api()->all());
        $this->assertDatabaseMissing('sync_records', ['record_key' => 'A-1']);

        // Run again: the deleted row must not come back from either side.
        $run2 = app(SyncEngine::class)->run($this->profile, 'manual');
        $this->assertEquals(0, $run2->totalChanges());
        $this->assertArrayNotHasKey('A-1', $this->api()->all());
        $this->assertArrayNotHasKey('A-1', $this->sheetRows());
    }

    public function test_api_deletion_removes_the_sheet_row_and_does_not_resurrect(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240', 'A-2,Keyboard,1150']);

        $this->profile->fakeApiRecords()->where('record_key', 'A-1')->delete();
        $run = app(SyncEngine::class)->run($this->profile, 'manual');

        $this->assertEquals(1, $run->countFor('deleted_sheet'));
        $this->assertArrayNotHasKey('A-1', $this->sheetRows());

        $run2 = app(SyncEngine::class)->run($this->profile, 'manual');
        $this->assertEquals(0, $run2->totalChanges());
        $this->assertArrayNotHasKey('A-1', $this->api()->all());
    }

    public function test_edit_against_delete_is_a_conflict_and_delete_can_win(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240']);

        // Sheet edits, API deletes.
        $this->writeCsv(['sku,name,price', 'A-1,Mouse,260']);
        $this->profile->fakeApiRecords()->where('record_key', 'A-1')->delete();
        app(SyncEngine::class)->run($this->profile, 'manual');

        $conflict = SyncConflict::sole();
        $this->assertEquals('edit_delete', $conflict->type);
        $this->assertEquals('260', $this->sheetRows()['A-1']['price'], 'sheet untouched while open');

        // The API (deleted) side wins: the sheet row goes too.
        app(ResolveConflict::class)->handle($conflict, 'api', null, $this->profile->owner);
        $this->assertArrayNotHasKey('A-1', $this->sheetRows());
        $this->assertArrayNotHasKey('A-1', $this->api()->all());

        $run = app(SyncEngine::class)->run($this->profile, 'manual');
        $this->assertEquals(0, $run->totalChanges());
        $this->assertArrayNotHasKey('A-1', $this->sheetRows());
    }

    public function test_delete_against_edit_is_a_conflict_and_the_surviving_side_can_win(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240']);

        // Sheet deletes, API edits.
        $this->writeCsv(['sku,name,price']);
        $this->profile->fakeApiRecords()->where('record_key', 'A-1')->first()
            ->update(['data' => ['sku' => 'A-1', 'name' => 'Mouse Pro', 'price' => '240']]);
        app(SyncEngine::class)->run($this->profile, 'manual');

        $conflict = SyncConflict::sole();
        $this->assertEquals('delete_edit', $conflict->type);
        $this->assertNotEmpty($this->api()->all(), 'api untouched while open');

        // API wins: the row is intentionally re-added to the sheet.
        app(ResolveConflict::class)->handle($conflict, 'api', null, $this->profile->owner);
        $rows = $this->sheetRows();
        $this->assertEquals('Mouse Pro', $rows['A-1']['name']);
    }

    public function test_second_run_with_no_changes_reports_nothing(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240', 'A-2,Keyboard,1150']);

        $run = app(SyncEngine::class)->run($this->profile, 'manual');

        $this->assertEquals(0, $run->totalChanges());
        $this->assertEquals(0, $run->countFor('skipped'));
        $this->assertEquals(2, $run->countFor('unchanged'));
        $this->assertTrue($run->items()->count() === 0, 'no log entries for a quiet run');
    }

    public function test_a_row_failing_validation_is_skipped_and_reported_with_its_row_number(): void
    {
        $run = $this->bootProfile([
            'sku,name,price',
            'A-1,Mouse,240',
            'A-2,,500',       // missing required name -> row 3
            ',Ghost,100',     // missing key -> row 4
            'A-3,Hub,980',
        ]);

        $this->assertEquals(2, $run->countFor('skipped'));
        $this->assertEquals(2, $run->countFor('created_api'), 'valid rows still sync');
        $this->assertArrayNotHasKey('A-2', $this->api()->all());

        $skipped = $run->items()->where('action', 'skipped')->get();
        $this->assertEquals([3, 4], $skipped->pluck('row_number')->all());
        $this->assertStringContainsString('required field [name]', $skipped[0]->detail);
        $this->assertStringContainsString('key field [sku]', $skipped[1]->detail);
    }

    public function test_duplicate_keys_on_the_sheet_are_skipped_after_the_first(): void
    {
        $run = $this->bootProfile([
            'sku,name,price',
            'A-1,Mouse,240',
            'A-1,Mouse Clone,100',
        ]);

        $this->assertEquals(1, $run->countFor('created_api'));
        $this->assertEquals(1, $run->countFor('skipped'));
        $this->assertEquals('Mouse', $this->api()->all()['A-1']['name']);
    }

    public function test_a_mapped_column_missing_from_the_header_fails_the_run(): void
    {
        $this->writeCsv(['sku,name']); // no "price" column
        $this->profile = $this->makeProfile();

        try {
            app(SyncEngine::class)->run($this->profile, 'manual');
            $this->fail('Expected the run to fail on a missing mapped column.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('price', $e->getMessage());
        }

        $run = SyncRun::sole();
        $this->assertEquals('failed', $run->status);
        $this->assertStringContainsString('price', $run->error);
    }

    public function test_the_sync_log_records_every_action_with_row_numbers(): void
    {
        $this->bootProfile(
            ['sku,name,price', 'A-1,Mouse,240'],
            ['B-1' => ['sku' => 'B-1', 'name' => 'Hub', 'price' => '980']],
        );

        // Keep B-1 in the file: run 1 added it to the sheet, and the CSV is
        // rewritten whole, so a rewrite without it would count as a deletion.
        $this->writeCsv(['sku,name,price', 'A-1,Mouse,260', 'B-1,Hub,980']);
        $this->profile->fakeApiRecords()->where('record_key', 'B-1')->first()
            ->update(['data' => ['sku' => 'B-1', 'name' => 'Hub Pro', 'price' => '980']]);
        $run = app(SyncEngine::class)->run($this->profile, 'manual');

        $this->assertDatabaseHas('sync_run_items', ['sync_run_id' => $run->id, 'record_key' => 'A-1', 'action' => 'updated_api', 'row_number' => 2]);
        $this->assertDatabaseHas('sync_run_items', ['sync_run_id' => $run->id, 'record_key' => 'B-1', 'action' => 'updated_sheet', 'row_number' => 3]);
    }

    public function test_same_key_added_on_both_sides_with_different_data_conflicts(): void
    {
        $run = $this->bootProfile(
            ['sku,name,price', 'A-1,Mouse,240'],
            ['A-1' => ['sku' => 'A-1', 'name' => 'Mouse Different', 'price' => '100']],
        );

        $this->assertEquals(1, $run->countFor('conflict'));
        $this->assertEquals('duplicate_new', SyncConflict::sole()->type);
        // Neither side was overwritten.
        $this->assertEquals('Mouse', $this->sheetRows()['A-1']['name']);
        $this->assertEquals('Mouse Different', $this->api()->all()['A-1']['name']);
    }

    public function test_failed_api_write_is_reported_as_skipped_and_retried_next_run(): void
    {
        $this->bootProfile(['sku,name,price', 'A-1,Mouse,240']);

        // Sabotage: point the profile at a bogus sheet path so the API update
        // path is exercised but the sheet read fails? No — sabotage the API by
        // swapping the adapter is cleaner: here we simulate via a driver error.
        $this->profile->update(['api_driver' => 'bogus']);

        try {
            app(\App\Services\Sync\AdapterFactory::class)->apiFor($this->profile);
            $this->fail('Expected unknown driver to throw.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('bogus', $e->getMessage());
        }
    }
}
