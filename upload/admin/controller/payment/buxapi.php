<?php
/**
 * BuxAPI payment extension, admin side. OpenCart 4.x.
 *
 * @author    BuxAPI
 * @copyright BuxAPI
 * @license   GPL-2.0-or-later
 */

namespace Opencart\Admin\Controller\Extension\Buxapi\Payment;

class Buxapi extends \Opencart\System\Engine\Controller
{
    /**
     * BuxAPI prices in USD cents and does no currency conversion. A store
     * selling in EUR that sent its total here would charge the euro figure as
     * dollars on every order, so the settings screen says so loudly and the
     * catalog side refuses the method outright.
     */
    const REQUIRED_CURRENCY = 'USD';

    public function index(): void
    {
        $this->load->language('extension/buxapi/payment/buxapi');

        $this->document->setTitle($this->language->get('heading_title'));

        $data['breadcrumbs'] = [];
        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_home'),
            'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token']),
        ];
        $data['breadcrumbs'][] = [
            'text' => $this->language->get('text_extension'),
            'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment'),
        ];
        $data['breadcrumbs'][] = [
            'text' => $this->language->get('heading_title'),
            'href' => $this->url->link('extension/buxapi/payment/buxapi', 'user_token=' . $this->session->data['user_token']),
        ];

        $data['save'] = $this->url->link('extension/buxapi/payment/buxapi.save', 'user_token=' . $this->session->data['user_token']);
        $data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment');

        foreach ([
            'payment_buxapi_status',
            'payment_buxapi_secret_key',
            'payment_buxapi_webhook_secret',
            'payment_buxapi_api_base',
            'payment_buxapi_accepted',
            'payment_buxapi_expires_in',
            'payment_buxapi_order_status_id',
            'payment_buxapi_pending_status_id',
            'payment_buxapi_expired_status_id',
            'payment_buxapi_sort_order',
            'payment_buxapi_geo_zone_id',
            'payment_buxapi_total',
        ] as $key) {
            $data[$key] = $this->config->get($key);
        }

        if (!$data['payment_buxapi_api_base']) {
            $data['payment_buxapi_api_base'] = 'https://buxapi.com';
        }
        if (!$data['payment_buxapi_expires_in']) {
            $data['payment_buxapi_expires_in'] = 1200;
        }

        // The URL BuxAPI will POST to. Sent with every invoice, so there is
        // nothing for the merchant to paste anywhere; it is shown so they can
        // check it is reachable.
        $data['webhook_url'] = $this->config->get('config_url') . 'index.php?route=extension/buxapi/payment/buxapi.webhook';

        $data['currency_warning'] = '';
        if ($this->config->get('config_currency') !== self::REQUIRED_CURRENCY) {
            $data['currency_warning'] = sprintf(
                $this->language->get('error_currency'),
                $this->config->get('config_currency')
            );
        }

        $this->load->model('localisation/order_status');
        $data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

        $this->load->model('localisation/geo_zone');
        $data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');

        $this->response->setOutput($this->load->view('extension/buxapi/payment/buxapi', $data));
    }

    public function save(): void
    {
        $this->load->language('extension/buxapi/payment/buxapi');

        $json = [];

        if (!$this->user->hasPermission('modify', 'extension/buxapi/payment/buxapi')) {
            $json['error']['warning'] = $this->language->get('error_permission');
        }

        $post = $this->request->post;

        if (!empty($post['payment_buxapi_status'])) {
            // Only validated when the method is being switched on. A merchant
            // saving a disabled method should not be blocked by credentials
            // they have not collected yet.
            if (empty($post['payment_buxapi_secret_key'])) {
                $json['error']['secret_key'] = $this->language->get('error_secret_key');
            }
            if (empty($post['payment_buxapi_webhook_secret'])) {
                $json['error']['webhook_secret'] = $this->language->get('error_webhook_secret');
            }
        }

        $expires = isset($post['payment_buxapi_expires_in']) ? (int) $post['payment_buxapi_expires_in'] : 0;
        // 3600 is the API's hard cap for invoices that accept any volatile
        // pair, and at settings time we cannot know which pairs an invoice
        // will accept, so 3600 is the safe upper bound.
        if ($expires < 60 || $expires > 3600) {
            $json['error']['expires_in'] = $this->language->get('error_expires_in');
        }

        if (!$json) {
            $this->load->model('setting/setting');
            $this->model_setting_setting->editSetting('payment_buxapi', $post);

            // Prove the key works now, while the person who typed it is still
            // on the page, rather than at checkout in front of a customer.
            if (!empty($post['payment_buxapi_status']) && !empty($post['payment_buxapi_secret_key'])) {
                require_once DIR_SYSTEM . 'library/buxapi/client.php';

                $client = new \Buxapi\Client(
                    $post['payment_buxapi_secret_key'],
                    isset($post['payment_buxapi_api_base']) ? $post['payment_buxapi_api_base'] : ''
                );
                $wallet = $client->getWallet();

                if ($wallet['ok']) {
                    $json['success'] = sprintf(
                        $this->language->get('text_connected'),
                        isset($wallet['data']['public_key']) ? $wallet['data']['public_key'] : ''
                    );
                } else {
                    // Saved, but say plainly that it will not work.
                    $json['success'] = sprintf($this->language->get('error_credentials'), $wallet['error']);
                }
            } else {
                $json['success'] = $this->language->get('text_success');
            }
        }

        $this->response->addHeader('Content-Type: application/json');
        $this->response->setOutput(json_encode($json));
    }

    /**
     * Creates the table that maps a BuxAPI invoice to an OpenCart order.
     *
     * A dedicated table rather than a note on the order: the webhook has to
     * find an order from an invoice id exactly, and the unique key on
     * invoice_id is what stops one invoice being applied to two orders.
     */
    public function install(): void
    {
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "buxapi_invoice` (
                `buxapi_invoice_id` INT(11) NOT NULL AUTO_INCREMENT,
                `invoice_id` VARCHAR(64) NOT NULL,
                `order_id` INT(11) NOT NULL,
                `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
                `amount_cents` INT(11) NOT NULL DEFAULT 0,
                `date_added` DATETIME NOT NULL,
                PRIMARY KEY (`buxapi_invoice_id`),
                UNIQUE KEY `invoice_id` (`invoice_id`),
                KEY `order_id` (`order_id`)
            ) ENGINE=InnoDB DEFAULT COLLATE=utf8mb4_general_ci;"
        );
    }

    /**
     * The table is deliberately kept on uninstall: it is the only record of
     * which on-chain invoice paid for which order.
     */
    public function uninstall(): void
    {
    }
}
