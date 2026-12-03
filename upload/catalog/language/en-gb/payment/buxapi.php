<?php
// Storefront strings. OpenCart 4.x.

// Heading
$_['heading_title']       = 'Cryptocurrency (BuxAPI)';

// Text
$_['text_title']          = 'Pay with Bitcoin, Litecoin, or USDC, USDT or DAI on Base, Ethereum, Polygon, BNB Chain or Solana';
$_['button_confirm']      = 'Confirm and pay';
$_['text_invoice_created'] = 'BuxAPI invoice %s created. Waiting for payment.';
$_['text_paid']           = 'BuxAPI invoice %s paid. Received: %s';
$_['text_overpaid']       = 'The customer overpaid. Refund the difference manually if you wish.';
$_['text_detected']       = 'BuxAPI has seen a payment on-chain. Waiting for confirmation.';
$_['text_underpaid']      = 'BuxAPI: the customer underpaid. Received so far: %s';
$_['text_expired']        = 'BuxAPI invoice expired without payment.';

// Errors shown to the customer. Deliberately non-specific: the detail goes to
// the log, where the merchant can read it, and not to the person at checkout.
$_['error_order']         = 'We could not find your order. Please start the checkout again.';
$_['error_unavailable']   = 'This payment method is not available for this order.';
$_['error_invoice']       = 'We could not start the crypto payment. Please try again, or choose another payment method.';
