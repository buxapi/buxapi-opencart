<?php
/**
 * BuxAPI payment extension, storefront model. OpenCart 4.x.
 *
 * @author    BuxAPI
 * @copyright BuxAPI
 * @license   GPL-2.0-or-later
 */

namespace Opencart\Catalog\Model\Extension\Buxapi\Payment;

class Buxapi extends \Opencart\System\Engine\Model
{
    const REQUIRED_CURRENCY = 'USD';

    /**
     * Offer the method, when it can actually work.
     *
     * Every condition below is a way the method would otherwise fail AFTER the
     * customer picked it: no credentials means no invoice can be created, no
     * webhook secret means no payment could ever be confirmed, and a non-USD
     * currency means the amount would be wrong. Not offering is the better
     * failure in all three cases.
     *
     * @param array $address
     *
     * @return array
     */
    public function getMethods(array $address = []): array
    {
        $this->load->language('extension/buxapi/payment/buxapi');

        if (!$this->config->get('payment_buxapi_status')) {
            return [];
        }

        if (!$this->config->get('payment_buxapi_secret_key') || !$this->config->get('payment_buxapi_webhook_secret')) {
            return [];
        }

        if ($this->session->data['currency'] !== self::REQUIRED_CURRENCY) {
            return [];
        }

        // Order total floor, in the store's base currency.
        if ((float) $this->config->get('payment_buxapi_total') > 0
            && (float) $this->config->get('payment_buxapi_total') > (float) $this->cart->getSubTotal()) {
            return [];
        }

        if ($this->config->get('payment_buxapi_geo_zone_id') && !empty($address)) {
            $query = $this->db->query(
                "SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "zone_to_geo_zone`
                 WHERE `geo_zone_id` = '" . (int) $this->config->get('payment_buxapi_geo_zone_id') . "'
                   AND `country_id` = '" . (int) $address['country_id'] . "'
                   AND (`zone_id` = '" . (int) $address['zone_id'] . "' OR `zone_id` = '0')"
            );

            if (!$query->row['total']) {
                return [];
            }
        }

        $option_data['buxapi'] = [
            'code' => 'buxapi.buxapi',
            'name' => $this->language->get('heading_title'),
        ];

        return [
            'code' => 'buxapi',
            'name' => $this->language->get('heading_title'),
            'option' => $option_data,
            'sort_order' => $this->config->get('payment_buxapi_sort_order'),
        ];
    }

    /**
     * Record the invoice against the order.
     *
     * ON DUPLICATE KEY on the unique invoice_id makes a retried confirm step
     * idempotent: BuxAPI returns the same invoice for a repeated order_id, and
     * this stores it once.
     */
    public function addInvoice(string $invoice_id, int $order_id, int $amount_cents): void
    {
        $this->db->query(
            "INSERT INTO `" . DB_PREFIX . "buxapi_invoice`
             SET `invoice_id` = '" . $this->db->escape($invoice_id) . "',
                 `order_id` = '" . (int) $order_id . "',
                 `status` = 'pending',
                 `amount_cents` = '" . (int) $amount_cents . "',
                 `date_added` = NOW()
             ON DUPLICATE KEY UPDATE `order_id` = '" . (int) $order_id . "'"
        );
    }

    /**
     * @return array
     */
    public function getInvoice(string $invoice_id): array
    {
        $query = $this->db->query(
            "SELECT * FROM `" . DB_PREFIX . "buxapi_invoice`
             WHERE `invoice_id` = '" . $this->db->escape($invoice_id) . "'"
        );

        return $query->num_rows ? $query->row : [];
    }

    public function setStatus(string $invoice_id, string $status): void
    {
        $this->db->query(
            "UPDATE `" . DB_PREFIX . "buxapi_invoice`
             SET `status` = '" . $this->db->escape($status) . "'
             WHERE `invoice_id` = '" . $this->db->escape($invoice_id) . "'"
        );
    }
}
