<?php

use App\Models\NewsModel;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * View counting against a throwaway news_views table.
 *
 * @group needs-db
 *
 * @internal
 */
final class TrackViewTest extends CIUnitTestCase
{
    private function createTable(bool $withDetails): void
    {
        $forge  = Database::forge();
        $fields = [
            'id'        => ['type' => 'INTEGER', 'auto_increment' => true],
            'news_id'   => ['type' => 'INTEGER'],
            'viewed_at' => ['type' => 'DATETIME'],
            'viewer_ip' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
        ];
        if ($withDetails) {
            $fields['country_code'] = ['type' => 'CHAR', 'constraint' => 2, 'null' => true];
            $fields['user_agent']   = ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true];
        }
        $forge->addField($fields)->addKey('id', true)->createTable('news_views');
        Database::connect()->resetDataCache();
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (Database::connect()->DBDriver !== 'SQLite3') {
            $this->markTestSkipped('Creates and drops news_views: only for the in-memory test database.');
        }
    }

    protected function tearDown(): void
    {
        if (Database::connect()->DBDriver === 'SQLite3') {
            Database::forge()->dropTable('news_views', true);
            Database::connect()->resetDataCache();
        }
        \CodeIgniter\Config\Factories::reset('config');
        parent::tearDown();
    }

    public function testRepeatViewIsIgnoredForFiveMinutesAndNoPlainIpIsStored(): void
    {
        $this->createTable(true);
        config('Visitors')->hashKey = 'secret';
        $model = new NewsModel();
        $table = static fn () => Database::connect()->table('news_views');

        $this->assertTrue($model->trackView(1, '8.8.8.8', 'Mozilla/5.0 (Test)'));
        $this->assertSame('Mozilla/5.0 (Test)', $table()->get()->getRow()->user_agent);
        $this->assertFalse($model->trackView(1, '8.8.8.8'));
        $this->assertTrue($model->trackView(2, '8.8.8.8'));

        $table()->where('news_id', 1)->update(['viewed_at' => date('Y-m-d H:i:s', strtotime('-6 minutes'))]);
        $this->assertTrue($model->trackView(1, '8.8.8.8'));

        $this->assertSame(0, $table()->where('viewer_ip', '8.8.8.8')->countAllResults());
        $this->assertSame(3, array_sum(array_column($model->getViewsByCountry(), 'views')));
    }

    public function testViewsAreCountedBeforeTheColumnsExist(): void
    {
        $this->createTable(false);
        $model = new NewsModel();

        $this->assertTrue($model->trackView(1, '8.8.8.8', 'Mozilla/5.0 (Test)'));
        $this->assertNull($model->getViewsByCountry());
    }
}
