<?php

return [
    'cancellation_refund_percent' => (float) env('CANCELLATION_REFUND_PERCENT', 75),
    'cancellation_min_hours' => (int) env('CANCELLATION_MIN_HOURS', 24),
];
