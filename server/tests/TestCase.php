<?php

namespace Tests;

use App\Domain\Access\AccessService;
use App\Domain\Imports\ImportService;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Support\DocumentNumbers;
use App\Security\Reconfirm;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    /** One development signing key for the whole test run; its public half is trusted (tests are a development build). */
    public static ?array $licenseKeys = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (self::$licenseKeys === null) {
            $pair = sodium_crypto_sign_keypair();
            self::$licenseKeys = ['kid' => 'dev', 'secret' => sodium_crypto_sign_secretkey($pair), 'public' => base64_encode(sodium_crypto_sign_publickey($pair))];
        }
        config(['license.dev_public_key' => self::$licenseKeys['public'], 'license.public_keys' => []]);
        LicenseManager::forget();
        AccessService::$limitCompanyWide = false;
        Reconfirm::$assumeConfirmed = true; // "confirm it's you" before payments: ReconfirmTest checks it
        ImportService::$backgroundFrom = 500;
        DocumentNumbers::$outerTransactions = 1; // RefreshDatabase wraps each test: a number taken outside the document's own transaction must still fail
        $this->auditRowsNeedTheirOwnTransaction();
    }

    /**
     * Long exports and bulk changes call set_time_limit() so a big job is not cut short on a live server. The whole test run
     * is one PHP process, and on Windows the limit counts clock time: a limit set by one test would stop every test after
     * it once that time had passed. Each test's limit ends with the test.
     */
    protected function tearDown(): void
    {
        set_time_limit(0);
        parent::tearDown();
    }

    /**
     * Audit rows and outbox events must be written inside the change's own transaction. RefreshDatabase wraps each test
     * in one, so AuditLog and Outbox never refuse a stray row in a test, while they do on a real server. Here the test's
     * own transaction does not count.
     */
    private function auditRowsNeedTheirOwnTransaction(): void
    {
        if (! in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            return;
        }
        DB::listen(function (QueryExecuted $query) {
            if (preg_match('/^insert into "(audit_events|outbox_events)"/', $query->sql, $m) && $query->connection->transactionLevel() <= DocumentNumbers::$outerTransactions) {
                throw new LogicException("A row in {$m[1]} was written outside a transaction: on a real server this fails.");
            }
        });
    }
}
