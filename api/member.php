<?php
/** POST endpoint: member registration through a shared link (CSRF, link token, rate limit, validation). */
require __DIR__ . '/../includes/bootstrap.php';
PublicFormController::member();
