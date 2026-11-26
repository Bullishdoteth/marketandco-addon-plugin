<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Intentionally do not delete addon data on uninstall.
// Data removal should only happen on explicit admin action/delete flows.
