# RadicalMart Payment: CloudPayments

**RadicalMart Payment: CloudPayments** is a Joomla payment gateway plugin for **RadicalMart** and **RadicalMart
Express**. It connects the store's payment flow
to the CloudPayments API and redirects customers to a hosted payment page.

## Purpose

The plugin creates payment invoices, validates payment notifications and updates
the corresponding order status. RadicalMart provides the order data and totals;
the Fiscalization plugin prepares fiscal receipt data.

## What this plugin does

- Creates invoices through the CloudPayments API.
- Redirects customers to the CloudPayments payment page.
- Supports email and SMS invoice delivery using the order's contact details.
- Validates callback signatures and retrieves transaction details from CloudPayments.
- Matches transactions to orders and processes payments with the `Completed` status.
- Records invoice creation and completed payments in the order history.
- Passes prepared fiscal receipt data to CloudKassir through CloudPayments.
- Supports optional conversion of payment and receipt amounts to RUB.

## Payment flow

1. RadicalMart or RadicalMart Express prepares an order for payment.
2. The plugin checks the payment method settings and order status.
3. CloudPayments creates an invoice and returns its payment URL.
4. The customer follows the URL and completes the payment.
5. The plugin receives a callback, validates its HMAC signature and requests the transaction details.
6. After checking the transaction and order identifiers and the `Completed` status,
   the plugin applies the paid order status and records the transaction.

## Configuration

Configure the CloudPayments payment method in RadicalMart. For RadicalMart Express,
select CloudPayments in the component's payment settings.

Configure CloudPayments payment notifications to send callbacks to the payment
endpoint used by your store.

| Setting               | Purpose                                                              |
|-----------------------|----------------------------------------------------------------------|
| Public ID             | Identifies the CloudPayments merchant account.                       |
| API Secret            | Authenticates API requests and validates callback signatures.        |
| Send Email / Send SMS | Controls invoice delivery using the customer's order contacts.       |
| Payment Available     | Selects the order statuses that allow payment in RadicalMart.        |
| Order Paid            | Selects the status applied after a completed payment in RadicalMart. |
| Organization tax ID   | Supplies the merchant's INN for the fiscal receipt.                  |
| Taxation system       | Selects a taxation system or uses the CloudKassir account settings.  |
| Place of settlement   | Supplies the place of settlement for the fiscal receipt.             |

RadicalMart Express uses predefined payment availability and paid statuses.

### Currency conversion

Payments use the order currency by default. In RadicalMart, **Convert to RUB**
enables conversion using the rates entered for the store's non-RUB currencies.
Each rate specifies how many RUB equal one unit of the source currency.

When a rate is configured, the plugin converts the payment amount and any fiscal
receipt item amounts to RUB before creating the invoice.

## Fiscalization

Receipt items, discounts, VAT rates and fiscal attributes are supplied by the **RadicalMart Fiscalization** plugin.
This plugin maps the prepared data to the
CloudKassir receipt format and includes it in the invoice request.

The payment method provides the merchant's tax ID, taxation system and place of
settlement. Receipt contents are prepared through the Fiscalization integration.

## Logs and troubleshooting

Invoice creation and completed transactions appear in the order history.
Errors are written to the configured Joomla log directory:

- `plg_radicalmart_payment_cloudpayments.pay.error.php` — invoice creation errors.
- `plg_radicalmart_payment_cloudpayments.callback.error.php` — callback processing errors.

Error records include the processing stage, order and transaction identifiers,
and request or response data available at the point of failure. API response
errors include the HTTP status, content type and response body. Failures to update
an order status also include the model's error messages.

When component debugging is enabled, additional traces are recorded under
`payment.pay` and `payment.callback`. Use the callback error log and debug trace
to investigate orders whose payment status did not change.
