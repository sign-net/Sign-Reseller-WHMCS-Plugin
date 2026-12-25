<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Admin\Portals;

use SignNet\ResellerApi\Exception\ApiException;
use SignNet\ResellerApi\Model\PrivateLabel;
use SignNet\Whmcs\Admin\AdminRequest;
use SignNet\Whmcs\Admin\Page;
use SignNet\Whmcs\Db\ServiceRepository;
use SignNet\Whmcs\Import\ImportException;
use SignNet\Whmcs\Import\ImportForm;
use SignNet\Whmcs\Import\ImportOrder;
use SignNet\Whmcs\Import\OrderCalls;
use SignNet\Whmcs\Import\PortalImport;
use SignNet\Whmcs\Import\ProductOffers;
use SignNet\Whmcs\Import\WhmcsClient;
use SignNet\Whmcs\Provisioning\InvalidOrderException;
use SignNet\Whmcs\Support\ErrorText;
use SignNet\Whmcs\Support\Notice;

/**
 * The last step of an import: how WHMCS bills the client for the portal. Submitting it runs the import.
 */
final class ImportFormPage implements Page
{
    public function __construct(
        private readonly int $serverId,
        private readonly PrivateLabel $portal,
        private readonly WhmcsClient $client,
    ) {
    }

    /**
     * @throws ImportException
     */
    public function render(AdminRequest $request): string
    {
        $offers = ProductOffers::forClient($this->client, $this->portal->package?->packageId);
        $paymentMethods = OrderCalls::paymentMethods();
        $form = $request->isPost()
            ? ImportForm::fromPost($request->form())
            : new ImportForm(paymentMethod: $this->client->paymentMethod);
        $problems = $request->isPost() ? $form->problems($offers, $paymentMethods) : [];
        if ($request->isPost() && $problems === []) {
            try {
                return $this->import($form->order($this->serverId, $this->portal->tenantId, $this->client, $offers))
                    . ImportTable::render($request);
            } catch (ImportException | InvalidOrderException | ApiException $refusal) {
                $problems = [ErrorText::describe($refusal)];
            }
        }
        $view = new ImportFormView(
            $this->portal,
            $this->client,
            ImportHeader::url($request, $this->serverId, $this->portal->tenantId),
        );

        return ImportHeader::render($this->serverId, $this->portal)
            . NoticeList::render($problems === [] ? [] : [Notice::notDone(...$problems)])
            . $view->render($offers, $paymentMethods, $form);
    }

    /**
     * @return string What came of it.
     *
     * @throws ImportException When nothing was made, or the import could not tell which service was.
     * @throws InvalidOrderException
     * @throws ApiException
     */
    private function import(ImportOrder $order): string
    {
        try {
            return ImportNotices::done($order, (new PortalImport(new ServiceRepository()))->run($order));
        } catch (ImportException $stopped) {
            if ($stopped->serviceId === null) {
                throw $stopped;
            }

            return ImportNotices::unfinished($order, $stopped, $stopped->serviceId);
        }
    }
}
