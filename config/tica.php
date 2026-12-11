<?php

return [
    'ticket_transfer_expiry_hours' => (int) env('TICKET_TRANSFER_EXPIRY_HOURS', 48),

    /*
     * Operations pages in admin (incidents, webhook delivery, audit trail and
     * operations exports). Hidden by default: the routes answer 404 and every
     * link to them is removed. Set TICA_OPERATIONS_ENABLED=true to bring them back.
     */
    'operations_enabled' => (bool) env('TICA_OPERATIONS_ENABLED', false),
];
