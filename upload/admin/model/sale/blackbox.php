<?php
require_once DIR_SYSTEM . 'library/codecart/blackbox_store.php';

// OpenCart MVC entry point; the same service is used by protected Cron.
class ModelSaleBlackbox extends \CodeCart\Integration\BlackBoxStore {}
