<?php
/**
 * BuxAPI HTTP client and webhook verification, for OpenCart.
 *
 * Plain cURL, no dependencies: OpenCart ships no HTTP abstraction that is
 * stable across 4.x point releases, and a vendored one would collide with the
 * store's own.
 *
 * @author    BuxAPI
 * @copyright BuxAPI
 * @license   GPL-2.0-or-later
 */

namespace Buxapi;

class Client
{
    const DEFAULT_BASE_URL = 'https://buxapi.com';
    const TIMEOUT = 30;

    /** Reject a delivery whose timestamp is further than this from now. */
    const TOLERANCE_SECONDS = 300;

    /** @var string */
    private $baseUrl;

    /** @var string */
    private $secretKey;

    public function __construct($secretKey, $baseUrl = '')
    {
        $this->secretKey = trim((string) $secretKey);
        $baseUrl = trim((string) $baseUrl);
        $this->baseUrl = rtrim($baseUrl !== '' ? $baseUrl : self::DEFAULT_BASE_URL, '/');
    }

    /**
     * Create an invoice.
     *
     * order_id is unique per BuxAPI wallet. Sending one that already exists
     * returns the ORIGINAL invoice instead of creating a second, so a customer
     * who reloads the confirm step is never billed twice.
     *
     * @param array $args
     *
     * @return array{ok:bool,data:array,error:string}
     */
    public function createInvoice(array $args)
    {
        $body = [
            'amount' => (int) $args['amount_cents'],
            'currency' => 'usd',
        ];

        foreach (['order_id', 'success_url', 'cancel_url', 'webhook_url'] as $key) {
            if (!empty($args[$key])) {
                $body[$key] = $args[$key];
            }
        }
        if (!empty($args['accepted']) && is_array($args['accepted'])) {
            $body['accepted'] = array_values($args['accepted']);
        }
        if (!empty($args['expires_in'])) {
            $body['expires_in'] = (int) $args['expires_in'];
        }
        if (!empty($args['metadata']) && is_array($args['metadata'])) {
            $body['metadata'] = $args['metadata'];
        }

        return $this->request('POST', '/v1/invoices', $body);
    }

    /**
     * @param string $invoiceId
     *
     * @return array{ok:bool,data:array,error:string}
     */
    public function getInvoice($invoiceId)
    {
        return $this->request('GET', '/v1/invoices/' . rawurlencode($invoiceId));
    }

    /**
     * @return array{ok:bool,data:array,error:string}
     */
    public function getWallet()
    {
        return $this->request('GET', '/v1/wallet');
    }

    /**
     * Verify a webhook signature.
     *
     * Header: t=<unix seconds>,v1=<hmac sha256 hex>
     * Signed: "<t>.<raw body>"
     *
     * $rawBody must be the bytes as received. Decoding and re-encoding the
     * JSON changes key order and spacing, and no signature over the result can
     * match.
     *
     * @param string $rawBody
     * @param string $header
     * @param string $secret
     *
     * @return bool
     */
    public static function verifySignature($rawBody, $header, $secret)
    {
        $header = trim((string) $header);
        if ($header === '' || (string) $secret === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $header) as $piece) {
            $bits = explode('=', trim($piece), 2);
            if (count($bits) === 2) {
                $parts[trim($bits[0])] = trim($bits[1]);
            }
        }

        if (empty($parts['t']) || empty($parts['v1'])) {
            return false;
        }

        $timestamp = (int) $parts['t'];
        if (abs(time() - $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, (string) $secret);

        // hash_equals, never ===: a short-circuiting comparison leaks how much
        // of the signature was correct through its timing.
        return hash_equals($expected, $parts['v1']);
    }

    /**
     * @param string     $method
     * @param string     $path
     * @param array|null $body
     *
     * @return array{ok:bool,data:array,error:string}
     */
    private function request($method, $path, $body = null)
    {
        if ($this->secretKey === '') {
            return ['ok' => false, 'data' => [], 'error' => 'No BuxAPI private key is configured'];
        }

        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Accept: application/json',
            'User-Agent: BuxAPI-OpenCart/1.0.0',
        ];

        $ch = curl_init($this->baseUrl . $path);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::TIMEOUT);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        // Never disable these. A payment API reached over an unverified
        // connection is one somebody else can answer for.
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'data' => [], 'error' => 'Could not reach BuxAPI: ' . $curlError];
        }

        $parsed = json_decode($raw, true);

        if ($status >= 200 && $status < 300) {
            if (!is_array($parsed)) {
                return ['ok' => false, 'data' => [], 'error' => 'BuxAPI returned an unreadable response'];
            }

            return ['ok' => true, 'data' => $parsed, 'error' => ''];
        }

        $message = isset($parsed['error']['message'])
            ? $parsed['error']['message']
            : 'BuxAPI returned HTTP ' . $status;

        return ['ok' => false, 'data' => is_array($parsed) ? $parsed : [], 'error' => $message];
    }
}
