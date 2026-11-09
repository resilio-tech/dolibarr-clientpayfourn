<?php

use PHPUnit\Framework\TestCase;

class ClientPayFournCheckTest extends TestCase
{
	private string $sandbox;

	protected function setUp(): void
	{
		$this->sandbox = sys_get_temp_dir().'/clientpayfourncheck_'.uniqid();
		mkdir($this->sandbox);

		file_put_contents($this->sandbox.'/main.inc.php', <<<'PHP'
<?php
define('MAIN_DB_PREFIX', 'llx_');

class StubDb
{
	public function query(string $sql): bool
	{
		return getenv('STUB_QUERY_FAILS') !== '1';
	}

	public function lasterror(): string
	{
		return 'stub sql error';
	}

	public function num_rows(bool $results): int
	{
		return 0;
	}

	public function close(): void
	{
	}
}

class StubLangs
{
	public function loadLangs(array $domains): void
	{
	}

	public function trans(string $key): string
	{
		return $key;
	}
}

class StubUser
{
	public int $socid = 0;

	public function hasRight(string $module, string $permission): bool
	{
		return true;
	}
}

function GETPOST(string $name, string $check = ''): string
{
	return $name === 'clientid' ? '1169' : '';
}

function dol_syslog(string $message, int $level = 0): void
{
}

function dol_print_error($db = null): void
{
	print 'This website or feature is currently temporarily not available';
}

$db = new StubDb();
$langs = new StubLangs();
$user = new StubUser();
PHP);

		file_put_contents($this->sandbox.'/run.php', <<<'PHP'
<?php
$_SERVER['CONTEXT_DOCUMENT_ROOT'] = __DIR__;
register_shutdown_function(function (): void {
	print '[status='.(int) http_response_code().']';
});
include $argv[1];
PHP);
	}

	protected function tearDown(): void
	{
		array_map('unlink', glob($this->sandbox.'/*'));
		rmdir($this->sandbox);
	}

	private function runCheck(bool $queryFails): string
	{
		$env = $queryFails ? 'STUB_QUERY_FAILS=1 ' : '';
		$command = $env.escapeshellarg(PHP_BINARY).' '.escapeshellarg($this->sandbox.'/run.php').' '.escapeshellarg(dirname(__DIR__, 3).'/clientpayfourncheck.php');

		return (string) shell_exec($command);
	}

	public function testQueryFailureReturnsServerErrorWithoutAnyBody(): void
	{
		$this->assertSame('[status=500]', $this->runCheck(true));
	}

	public function testSuccessfulQueryRendersTheLinkedInvoicesBlock(): void
	{
		$output = $this->runCheck(false);

		$this->assertStringContainsString('ClientPayFournFactureFournLinked', $output);
		$this->assertStringContainsString('id="clientpayfourn-canpay" data-canpay="1"', $output);
	}
}
