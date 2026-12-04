<?php

namespace App\Services;

use App\Entity\Contracts;
use App\Enum\NotificationServerEnum;
use App\Repository\ContractsRepository;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class NotificationContractServer
{
    public function __construct(
        private readonly ContractsRepository $contractsRepository,
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface     $logger
    )
    {

    }




    /**
     * @param Contracts $contracts
     * @return void
     * @throws \Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface
     */
    public function notify(Contracts $contracts): void
    {
        if ($contracts->isCanceled()) {
            return;
        }

        $items = $contracts->getSignatures()->toArray();

        // Without any signature there is no PDF to deliver: the webhook would carry
        // an empty "links" list, the source system rejects it and the periodic task
        // would resend it forever.
        if ($items === []) {
            $this->logger->warning('[NotificationContractServer] Finished contract has no signature; finish webhook not sent', [
                'contract_id' => $contracts->getId(),
                'access_key' => $contracts->getAccessKey(),
            ]);
            return;
        }

        $links = [];
        foreach ($items as $item) {
            if (empty($item->getLink())) {
                return;
            }
            $links[] = $item->getLink();
        }
        $post = [
            'cpf' => $contracts->getCpf(),
            'accessKey' => $contracts->getAccessKey(),
            'links' => $links,
            'action' => NotificationServerEnum::FINISH->name,
            'contractType' => $contracts->getContractType()
        ];

        try {
            $this->sendToServer($post);
            $contracts->setNotified(true);
            $this->contractsRepository->save($contracts);
        } catch (\Exception $exception) {
            $this->logger->critical($exception->getMessage(), [
                'cause' => $exception
            ]);
        }
    }

    /**
     * @param array $links
     * @param Contracts $contracts
     * @return void
     * @throws \Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface
     */
    public function sendToServer(array $post): void
    {


        $url = $_ENV['APPSUPORTE_WEBHOOK'];

        $response = $this->httpClient->request('POST', $url, [
            'query' => [
                'token' => $_ENV['API_TOKEN']
            ],
            'headers' => [
                'X-AUTH-TOKEN' => $_ENV['API_TOKEN']
            ],
            'json' => $post
        ]);

        $response->getContent();

    }

}