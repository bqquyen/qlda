<?php

return [
    'timezone' => 'Asia/Ho_Chi_Minh',
    'check_in_lead_minutes' => (int) env('ATTENDANCE_CHECK_IN_LEAD_MINUTES', 30),
    'check_out_grace_minutes' => (int) env('ATTENDANCE_CHECK_OUT_GRACE_MINUTES', 360),
    'late_grace_minutes' => (int) env('ATTENDANCE_LATE_GRACE_MINUTES', 0),
    'early_grace_minutes' => (int) env('ATTENDANCE_EARLY_GRACE_MINUTES', 0),
    'correction_margin_minutes' => (int) env('ATTENDANCE_CORRECTION_MARGIN_MINUTES', 720),
];
