<?php
/**
 * BuxAPI payment extension, storefront side. OpenCart 4.x.
 *
 * @author    BuxAPI
 * @copyright BuxAPI
 * @license   GPL-2.0-or-later
 */

namespace Opencart\Catalog\Controller\Extension\Buxapi\Payment;

class Buxapi extends \Opencart\System\Engine\Controller
{
    const REQUIRED_CURRENCY = 'USD';

    /**
     * The confirm button on the checkout page.
     */
    public function index(): string
    {
        $this->load->language('extension/buxapi/payment/buxapi');

        $data['confirm'] = $this->url->link(
            'extension/buxapi/payment/buxapi.confirm',
            'language=' . $this->config->get('config_language')
        );

        return $this->load->view('extension/buxapi/payment/buxapi', $data);
    }

    /**
     * Create the invoice and hand the storefront a URL to send the customer to.
     *
     * The OpenCart order already exists by this point (checkout created it);
     * this moves it to the merchant's "awaiting payment" status and attaches an
     * invoice. Only the webhook marks it paid.
     */
    public function confirm(): void
    {
        $this->load->language('extension/buxapi/payment/buxapi');

        $json = [];

        if (!isset($this->session->data['order_id'])) {
            $json['error'] = $this->language->get('error_order');
        }

        if (!$this->config->get('payment_buxapi_status')) {
            $json['error'] = $this->language->get('error_unavailable');
        }

        if (
            !isset($this->session->data['payment_method'])
            || !isset($this->session->data['payment_method']['code'])
            || $this->session->data['payment_method']['code'] !== 'buxapi.buxapi'
        ) {
            $json['error'] = $this->language->get('error_unavailable');
        }

        if (!$json) {
            $this->load->model('checkout/order');
            $this->load->model('extension/buxapi/payment/buxapi');

            $order_id = (int) $this->session->data['order_id'];
            $order_info = $this->model_checkout_order->getOrder($order_id);

            if (!$order_info) {
                $json['error'] = $this->language->get('error_order');
                $this->respond($json);

                return;
            }

            // Guard the currency here as well as in getMethods(). Charging a
            // euro figure as dollars must not be reachable by any path,
            // including a stale session or a direct call to this route.
            if ($order_info['currency_code'] !== self::REQUIRED_CURRENCY) {
                $json['error'] = $this->language->get('error_unavailable');
                $this->respond($json);

                return;
            }

            // total is in the store's base currency; currency_value converts it
            // to what the customer was shown. Multiplying a float by 100 and
            // casting is how 19.99 becomes 1998, hence round().
            $charged = (float) $order_info['total'] * (float) $order_info['currency_value'];
            $cents = (int) round($charged * 100);

            if ($cents <= 0) {
                $json['error'] = $this->language->get('error_order');
                $this->respond($json);

                return;
            }

            require_once DIR_SYSTEM . 'library/buxapi/client.php';

            $client = new \Buxapi\Client(
                (string) $this->config->get('payment_buxapi_secret_key'),
                (string) $this->config->get('payment_buxapi_api_base')
            );

            $store_url = $this->config->get('config_url');

            $invoice = $client->createInvoice([
                'amount_cents' => $cents,
                // Prefixed with the store id so several stores sharing one
                // BuxAPI wallet cannot collide on order number 1000.
                'order_id' => substr('oc_' . (int) $this->config->get('config_store_id') . '_' . $order_id, 0, 100),
                'success_url' => $store_url . 'index.php?route=checkout/success&language=' . $this->config->get('config_language'),
                'cancel_url' => $store_url . 'index.php?route=checkout/checkout&language=' . $this->config->get('config_language'),
                'webhook_url' => $store_url . 'index.php?route=extension/buxapi/payment/buxapi.webhook',
                'accepted' => $this->acceptedPairs(),
                'expires_in' => (int) $this->config->get('payment_buxapi_expires_in'),
                'metadata' => [
                    'source' => 'opencart',
                    'order_id' => (string) $order_id,
                    'store' => $store_url,
                ],
            ]);

            if (!$invoice['ok'] || empty($invoice['data']['checkout_url']) || empty($invoice['data']['id'])) {
                $this->log('invoice creation failed for order ' . $order_id . ': ' . $invoice['error']);
                $json['error'] = $this->language->get('error_invoice');
                $this->respond($json);

                return;
            }

            $this->model_extension_buxapi_payment_buxapi->addInvoice(
                (string) $invoice['data']['id'],
                $order_id,
                $cents
            );

            $pending = (int) $this->config->get('payment_buxapi_pending_status_id');
            if ($pending) {
                $this->model_checkout_order->addHistory(
                    $order_id,
                    $pending,
                    sprintf($this->language->get('text_invoice_created'), $invoice['data']['id']),
                    false
                );
            }

            $json['redirect'] = $invoice['data']['checkout_url'];
        }

        $this->respond($json);
    }

    /**
     * Webhook receiver.
     *
     * Public: anybody can POST here. Every effect is gated on the HMAC check,
     * which is the only thing between a stranger and a free order.
     */
    public function webhook(): void
    {
        if ($this->request->server['REQUEST_METHOD'] !== 'POST') {
            $this->finish(405, 'method not allowed');
        }

        // Raw bytes as received. Decoding and re-encoding the JSON changes key
        // order and spacing, and no signature over the result can match.
        $raw = file_get_contents('php://input');
        if ($raw === false || $raw === '') {
            $this->finish(400, 'empty body');
        }

        $secret = (string) $this->config->get('payment_buxapi_webhook_secret');
        if ($secret === '') {
            $this->log('webhook rejected: no webhook secret configured');
            $this->finish(500, 'not configured');
        }

        require_once DIR_SYSTEM . 'library/buxapi/client.php';

        $signature = isset($this->request->server['HTTP_X_BUXAPI_SIGNATURE'])
            ? $this->request->server['HTTP_X_BUXAPI_SIGNATURE']
            : '';

        if (!\Buxapi\Client::verifySignature($raw, $signature, $secret)) {
            $this->log('webhook rejected: signature did not verify');
            // Not 200: a genuine delivery that fails here should be retried.
            $this->finish(401, 'bad signature');
        }

        $event = isset($this->request->server['HTTP_X_BUXAPI_EVENT'])
            ? $this->request->server['HTTP_X_BUXAPI_EVENT']
            : '';
        $payload = json_decode($raw, true);

        if (!is_array($payload) || empty($payload['id'])) {
            $this->finish(400, 'malformed payload');
        }

        $this->load->model('extension/buxapi/payment/buxapi');
        $this->load->model('checkout/order');
        $this->load->language('extension/buxapi/payment/buxapi');

        $row = $this->model_extension_buxapi_payment_buxapi->getInvoice((string) $payload['id']);
        if (!$row) {
            // 200 on purpose: this invoice belongs to another store on the same
            // wallet, or its order was deleted. Retrying will not change that.
            $this->finish(200, 'no matching order');
        }

        $order_id = (int) $row['order_id'];
        $order_info = $this->model_checkout_order->getOrder($order_id);
        if (!$order_info) {
            $this->finish(200, 'order missing');
        }

        $this->model_extension_buxapi_payment_buxapi->setStatus(
            (string) $payload['id'],
            isset($payload['status']) ? (string) $payload['status'] : ''
        );

        $paid_status = (int) $this->config->get('payment_buxapi_order_status_id');
        $expired_status = (int) $this->config->get('payment_buxapi_expired_status_id');
        $current = (int) $order_info['order_status_id'];

        switch ($event) {
            case 'invoice.paid':
            case 'invoice.overpaid':
                if ($paid_status && $current === $paid_status) {
                    $this->finish(200, 'already applied');
                }

                // The invoice was created from this order's total. If the two
                // disagree the invoice is not this order's, and accepting it
                // would release goods at a price nobody agreed.
                $invoiced = isset($payload['amount']) ? (int) $payload['amount'] : 0;
                $expected = (int) $row['amount_cents'];
                if ($invoiced > 0 && $expected > 0 && $invoiced !== $expected) {
                    $this->log(
                        'amount mismatch on order ' . $order_id . ': invoice says ' . $invoiced
                        . ' cents, order was invoiced for ' . $expected
                    );
                    $this->finish(200, 'amount mismatch');
                }

                $note = sprintf(
                    $this->language->get('text_paid'),
                    (string) $payload['id'],
                    $this->describeReceived($payload)
                );
                if ($event === 'invoice.overpaid') {
                    $note .= ' ' . $this->language->get('text_overpaid');
                }

                $this->model_checkout_order->addHistory($order_id, $paid_status, $note, true);
                $this->finish(200, 'ok');

            // finish() exits, so no break is needed or reachable.
            case 'invoice.detected':
                $this->model_checkout_order->addHistory(
                    $order_id,
                    $current,
                    $this->language->get('text_detected'),
                    false
                );
                $this->finish(200, 'ok');

            case 'invoice.partially_paid':
                $this->model_checkout_order->addHistory(
                    $order_id,
                    $current,
                    sprintf($this->language->get('text_underpaid'), $this->describeReceived($payload)),
                    false
                );
                $this->finish(200, 'ok');

            case 'invoice.expired':
                if ($paid_status && $current === $paid_status) {
                    $this->finish(200, 'already paid');
                }
                if ($expired_status) {
                    $this->model_checkout_order->addHistory(
                        $order_id,
                        $expired_status,
                        $this->language->get('text_expired'),
                        false
                    );
                }
                $this->finish(200, 'ok');

                // no break
            default:
                $this->log('unhandled event ' . $event);
                $this->finish(200, 'ignored');
        }
    }

    /**
     * @return array
     */
    private function acceptedPairs(): array
    {
        $raw = trim((string) $this->config->get('payment_buxapi_accepted'));
        if ($raw === '') {
            return [];
        }

        $pairs = array_filter(array_map('trim', explode(',', strtolower($raw))));

        // Anything not shaped like chain:token is dropped rather than sent: the
        // API rejects the whole invoice for one malformed entry.
        return array_values(array_filter($pairs, static function ($pair) {
            return (bool) preg_match('/^[a-z0-9]+:[a-z0-9]+$/', $pair);
        }));
    }

    /**
     * Raw units on purpose: converting needs per-chain decimals, and a wrong
     * conversion in an audit note is worse than an exact raw figure.
     *
     * @param array $payload
     */
    private function describeReceived(array $payload): string
    {
        if (empty($payload['received']) || !is_array($payload['received'])) {
            return '-';
        }

        $parts = [];
        foreach ($payload['received'] as $pair => $amount) {
            $parts[] = $amount . ' ' . $pair;
        }

        return implode(', ', $parts);
    }

    /**
     * A local variable, never $this->log.
     *
     * OpenCart's Controller resolves undefined properties through the registry,
     * so assigning to $this->log would REPLACE the store's shared log service
     * for the rest of the request, sending everything else's output to
     * buxapi.log.
     */
    private function log(string $message): void
    {
        $log = new \Opencart\System\Library\Log('buxapi.log');
        $log->write($message);
    }

    /**
     * @param array $json
     */
    private function respond(array $json): void
    {
        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    private function finish(int $code, string $message): void
    {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode(['message' => $message]);
        exit;
    }
}
