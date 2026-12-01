<?php
/**
 * ======================================================================
 * Calos Software Hub — Entry Point & Redirect
 * ======================================================================
 */
require_once __DIR__ . '/config/database.php';

// Reindirizza al pannello amministrativo
header('Location: ' . get_base_url() . '/admin/index.php');
exit;
