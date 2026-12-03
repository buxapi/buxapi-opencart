<?php
// Admin strings. OpenCart 4.x.

// Heading
$_['heading_title']          = 'BuxAPI';

// Text
$_['text_extension']         = 'Extensions';
$_['text_success']           = 'Settings saved.';
$_['text_connected']         = 'Settings saved. Connected to BuxAPI wallet %s.';
$_['text_edit']              = 'Edit BuxAPI';
$_['text_credentials']       = 'Credentials';
$_['text_credentials_help']  = 'From the response when you created your wallet at buxapi.com/create. There is no account and no email involved.';
$_['text_behaviour']         = 'Behaviour';
$_['text_webhook_help']      = 'BuxAPI POSTs here when a payment confirms. It is sent with every invoice, so there is nothing to paste anywhere. It must be reachable from the public internet.';

// Entry
$_['entry_status']           = 'Status';
$_['entry_secret_key']       = 'Private key';
$_['entry_webhook_secret']   = 'Webhook secret';
$_['entry_api_base']         = 'API base URL';
$_['entry_accepted']         = 'Accepted chains and tokens';
$_['entry_expires_in']       = 'Payment window (seconds)';
$_['entry_order_status']     = 'Order status when paid';
$_['entry_pending_status']   = 'Order status while awaiting payment';
$_['entry_expired_status']   = 'Order status when the invoice expires';
$_['entry_total']            = 'Minimum order total';
$_['entry_geo_zone']         = 'Geo zone';
$_['entry_sort_order']       = 'Sort order';
$_['entry_webhook_url']      = 'Your webhook URL';

// Help
$_['help_secret_key']        = 'Your bux_sec_ key. It authenticates every API call, so treat it like a password. Never your recovery phrase.';
$_['help_webhook_secret']    = 'The whsec_ value from wallet creation. Without it no payment can be confirmed and the method stays hidden at checkout.';
$_['help_accepted']          = 'Comma separated, for example: base:usdc, solana:usdc, polygon:usdt. Leave empty to accept everything activated on your wallet, which is the usual choice.';
$_['help_expires_in']        = 'How long the quoted amount stays valid, between 60 and 3600. The API refuses longer windows on invoices that accept a volatile coin such as BTC, LTC, ETH, BNB or SOL, so 3600 is the safe maximum.';
$_['help_total']             = 'The order subtotal must reach this before the method is offered. BuxAPI itself refuses invoices under 1.00 USD.';
$_['help_api_base']          = 'Only change this if you were told to.';

// Error
$_['error_permission']       = 'You do not have permission to modify this extension.';
$_['error_secret_key']       = 'A private key is required to enable this method.';
$_['error_webhook_secret']   = 'A webhook secret is required: without it no payment can be confirmed.';
$_['error_expires_in']       = 'The payment window must be between 60 and 3600 seconds. The API refuses longer windows on invoices that accept a volatile coin such as BTC, LTC, ETH, BNB or SOL, and which pairs an invoice accepts is not known when saving settings.';
$_['error_credentials']      = 'Settings saved, but BuxAPI rejected the key: %s';
$_['error_currency']         = 'Your store currency is %s. BuxAPI prices in USD and does no currency conversion, so this method stays hidden at checkout until the store currency is USD.';
