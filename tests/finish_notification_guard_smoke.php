<?php

/**
 * Verifies that the finish webhook is only sent for a contract that can
 * actually be delivered to the source system:
 *  - a contract without any signature is never sent (it would carry an empty
 *    "links" list, which suporte-symfony rejects, and the periodic task would
 *    resend it forever);
 *  - a canceled contract is never sent;
 *  - a contract whose signatures all have a PDF link is sent once and flagged
 *    as notified.
 *
 * Run from app/: php tests/finish_notification_guard_smoke.php
 */

use App\Entity\Contracts;
use App\Entity\ContractSignature;
use App\Repository\ContractsRepository;
use App\Services\NotificationContractServer;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

require dirname(__DIR__) . '/vendor/autoload.php';

$_ENV['APPSUPORTE_WEBHOOK'] = 'http://suporte.test/webhook';
$_ENV['API_TOKEN'] = 'token';

final class InMemoryContractsRepository extends ContractsRepository
{
    public int $saved = 0;

    public function __construct()
    {
    }

    public function save(Contracts $contracts): void
    {
        $this->saved++;
    }
}

function contractWith(array $links, bool $canceled = false): Contracts
{
    $contract = (new Contracts())->setCpf('00000000000')->setAccessKey('1');
    foreach ($links as $link) {
        $signature = new ContractSignature();
        $signature->setLink($link);
        $contract->addSignature($signature);
    }
    if ($canceled) {
        $contract->cancel(new DateTimeImmutable());
    }

    return $contract;
}

function sentRequests(Contracts $contract, ?InMemoryContractsRepository $repository = null): int
{
    $requests = 0;
    $client = new MockHttpClient(function () use (&$requests) {
        $requests++;

        return new MockResponse('{"success":true}');
    });
    $notifier = new NotificationContractServer($repository ?? new InMemoryContractsRepository(), $client, new NullLogger());
    $notifier->notify($contract);

    return $requests;
}

$failures = [];
$check = function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . PHP_EOL;
    if (!$ok) {
        $failures[] = $label;
    }
};

$check(sentRequests(contractWith([])) === 0, 'a contract without signatures is not sent');
$check(sentRequests(contractWith(['https://pdf/1'], canceled: true)) === 0, 'a canceled contract is not sent');
$check(sentRequests(contractWith(['https://pdf/1', null])) === 0, 'a contract with a signature still without PDF is not sent');

$repository = new InMemoryContractsRepository();
$signed = contractWith(['https://pdf/1', 'https://pdf/2']);
$check(sentRequests($signed, $repository) === 1, 'a fully signed contract is sent once');
$check($signed->isNotified() === true && $repository->saved === 1, 'a fully signed contract is flagged as notified');

exit($failures === [] ? 0 : 1);
