<?php

namespace Tests\TorrentClients;

use ClarionApp\DownloadManagerBackend\TorrentClients\TransmissionClient;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The client against a real HTTP endpoint that answers as Transmission 4.1
 * does (tests/Support/transmission-stand-in.php, served by `php -S`).
 */
class TransmissionClientTest extends TestCase
{
    /** @var list<resource> */
    private array $servers = [];
    private string $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->log = tempnam(sys_get_temp_dir(), 'transmission-stand-in-');
    }

    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server);
            proc_close($server);
        }
        @unlink($this->log);
        parent::tearDown();
    }

    #[Test]
    public function check_is_true_only_for_a_finished_torrent(): void
    {
        $client = new TransmissionClient($this->standIn());

        $this->assertTrue($client->check('aaaa'), 'status 6 is finished');
        $this->assertFalse($client->check('bbbb'), 'still downloading');
        $this->assertFalse($client->check('zzzz'), 'not known to the daemon');
    }

    #[Test]
    public function add_answers_the_new_torrents_hash(): void
    {
        $client = new TransmissionClient($this->standIn());

        $this->assertSame('cccc', $client->add('magnet:?xt=urn:btih:cccc'));
    }

    #[Test]
    public function remove_removes_the_torrent_with_that_hash_by_its_id(): void
    {
        $client = new TransmissionClient($this->standIn());

        $client->remove('bbbb');

        $requests = array_map(static fn (string $line): array => json_decode($line, true), file($this->log, FILE_IGNORE_NEW_LINES));
        $this->assertSame(['torrent-get', 'torrent-remove'], array_column($requests, 'method'));
        $this->assertSame(['ids' => [2]], $requests[1]['arguments']);
    }

    #[Test]
    public function a_refused_call_throws_with_what_the_daemon_said(): void
    {
        $client = new TransmissionClient($this->standIn('failing'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Transmission refused torrent-get (HTTP/1.1 200 OK): invalid or corrupt torrent file');
        $client->check('aaaa');
    }

    #[Test]
    public function a_daemon_that_is_not_there_throws(): void
    {
        $address = $this->freeAddress();
        $client = new TransmissionClient($address);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Transmission did not answer torrent-get at http://{$address}/transmission/rpc.");
        $client->check('aaaa');
    }

    private function freeAddress(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        return $address;
    }

    /** Start the stand-in and answer its host:port once it accepts connections. */
    private function standIn(string $mode = 'ok'): string
    {
        $address = $this->freeAddress();
        $server = proc_open(
            [PHP_BINARY, '-S', $address, __DIR__.'/../Support/transmission-stand-in.php'],
            [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['TRANSMISSION_STAND_IN_MODE' => $mode, 'TRANSMISSION_STAND_IN_LOG' => $this->log] + getenv()
        );
        $this->assertIsResource($server, 'the stand-in starts');
        $this->servers[] = $server;

        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen(...explode(':', $address));
            if ($connection !== false) {
                fclose($connection);

                return $address;
            }
            usleep(50000);
        }
        $this->fail('the stand-in did not start listening');
    }
}
