# SuperPayments plugin for Magento 2

## Requirements

This plugin supports Magento2 version

* Magento >=2.4
* PHP >= 8.2.30


## How to install module using Composer:

1. Open a terminal and run the following command in your Magento directory:
```
composer require superpayments/superpayment "^2.0"
```
2. Set up the module by running the following commands:
```
php bin/magento module:enable Superpayments_SuperPayment
php bin/magento setup:upgrade
php bin/magento cache:flush
```
3. If you run Magento in production mode, you also must compile and deploy the module's static files:
```
php bin/magento setup:di:compile
php bin/magento setup:static-content:deploy
```

## Payment surcharges

Successful payment webhooks can include a VAT-inclusive `surchargeAmount` object:

```json
{"amount":600,"currency":"GBP","amountMultiplier":100}
```

`transactionAmount` remains the merchandise payment, excluding this fee. The module records the fee separately from products, adds its gross amount to the paid/grand totals, and shows **Corporate card surcharge** in the order/invoice totals, following the store’s **Tax → Orders, Invoices, Credit Memos Display Settings → Display Prices** setting. VAT is included in the tax total and its breakdown. At 20%, a £6 fee is £5 net plus £1 VAT. Product subtotal, inventory, shipping and reorder items are unaffected.

### Tax configuration

Set **Stores → Configuration → Sales → Payment Methods → Super Payments → Surcharge Tax Rate (%)** at default, website or store-view scope. A non-negative decimal percentage is accepted. `0` is an explicit zero rate; blank uses the merchant country from **General → Store Information → Country** (`general/store_information/country_id`). This is not the customer's billing/shipping country.

The supplied country defaults are GB = 20% and US = 0%. An explicit/inherited configured rate takes precedence. The field displays the effective rate and source. A missing/unmapped merchant country without an explicit rate requires reconciliation when a non-zero surcharge is received; other payments can proceed. Configuration saves warn about active stores without a resolvable rate.

Country defaults are native XML nodes, so a companion module can add/override individual entries in `etc/config.xml` without replacing the whole map:

```xml
<?xml version="1.0"?>
<config xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
        xsi:noNamespaceSchemaLocation="urn:magento:module:Magento_Store:etc/config.xsd">
    <default>
        <payment>
            <super_payment_gateway>
                <surcharge_tax_defaults>
                    <CA>5</CA>
                </surcharge_tax_defaults>
            </super_payment_gateway>
        </payment>
    </default>
</config>
```

The example rate is illustrative, not a tax recommendation. Declare `Superpayments_SuperPayment` in the companion module's `etc/module.xml` sequence. `app/etc/config.xml` does not provide this defaults merge. Refresh Magento configuration cache after deployment.

When configured, the rate is snapshotted before payment creation/proceed. Missing surcharge tax configuration does not block payment initiation; it requires reconciliation only if a successful webhook includes a non-zero surcharge. Existing attempts/orders keep their recorded rate when configuration changes. Net is rounded first in the webhook's units; VAT is gross minus net. Base amounts use the order's historical base-to-order exchange rate, with Magento monetary rounding and base VAT derived as base gross minus base net.

The total label can be customised per store view using **Surcharge Total Label** in the Super Payments payment configuration. Blank uses **Corporate card surcharge**. The label and tax display setting apply to order/invoice totals, emails, print views and PDFs. Including-tax mode shows net plus tax; both mode shows separately labelled excluding-tax and including-tax rows. This changes presentation only.

### Invoices, refunds and reconciliation

The whole fee is allocated to the first eligible invoice. Later invoices exclude it; cancelling its invoice releases the fee for a replacement. Allocation is checked beneath an order lock at persistence to reject stale concurrent invoice preparations. Duplicate webhooks continue to use the existing controller check.

Surcharge net and VAT are non-refundable, including offline/API refunds and positive credit-memo adjustments. Corporate card payments do not receive a Superpayments reward; surcharge handling does not change reward calculations. Automatic returns after late success on cancelled orders return `transactionAmount` only; the provider retains the surcharge. Cancelled orders do not receive a fulfilment invoice.

Malformed surcharge money, currency mismatch or an unresolved rate on an already-paid webhook records a reconciliation flag and order-history entry, logs the error, and prevents automatic/manual invoicing and refunds. Cancelled orders remain cancelled. Correct configuration or establish the correct money data, then request a corrected successful webhook from the provider. Do not manually clear the database flag to bypass reconciliation.

Order/invoice totals in admin/customer/guest areas, order/invoice emails, print views and invoice PDFs include the fee. Item templates are not replaced, preserving merchant theme customisations. Custom totals templates must render Magento’s registered totals to display the fee. No catalog product is created. Historical backfill and integration-specific exports/public API extension fields are not included.
