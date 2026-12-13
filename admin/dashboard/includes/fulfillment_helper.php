<?php
// admin/dashboard/includes/fulfillment_helper.php
// Website order fulfillment: how many copies of each item come from our own
// stock (deducted from inventory) and how many are managed from outside.
//
// order_items.store_qty   = copies given from our stock (NULL = not decided yet)
// order_items.outside_qty = copies managed from outside   (NULL = not decided yet)

/**
 * Add the fulfillment columns if they do not exist yet.
 * Must be called outside a transaction (ALTER TABLE commits implicitly).
 */
function ensureFulfillmentColumns(PDO $pdo): void
{
    static $done = false;
    if ($done) return;

    $cols = $pdo->query("SHOW COLUMNS FROM order_items")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('store_qty', $cols, true)) {
        $pdo->exec("ALTER TABLE order_items ADD COLUMN store_qty INT NULL DEFAULT NULL");
    }
    if (!in_array('outside_qty', $cols, true)) {
        $pdo->exec("ALTER TABLE order_items ADD COLUMN outside_qty INT NULL DEFAULT NULL");
    }
    $done = true;
}

/** Statuses at which the stock/outside split must be decided. */
const FULFILLMENT_STATUSES = ['Confirmed', 'Shipped', 'Delivered'];

/** Previous statuses from which a not-yet-allocated order must be allocated. */
const FULFILLMENT_FROM_STATUSES = ['Processing', 'On Hold', 'Confirmed', 'Cancelled'];
