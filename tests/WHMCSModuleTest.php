<?php

// Standalone checks for the module contract, without a WHMCS installation.
require __DIR__ . '/_bootstrap.php';

function checkModule($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$metadata = mediacpcloud_MetaData();
checkModule($metadata['RequiresServer'] === true, 'A Cloud server is required.');
checkModule($metadata['ListAccountsUniqueIdentifierField'] === 'domain', 'Server Sync must use the customer ID.');
checkModule($metadata['ListAccountsProductField'] === 'configoption1', 'Server Sync must use the selected plan.');

$options = mediacpcloud_ConfigOptions();
checkModule(array_keys($options) === ['plan', 'create_live', 'create_tv'], 'Changing option order breaks existing products.');
checkModule(is_callable($options['plan']['Loader']), 'Plan loader is unavailable.');

foreach (['CreateAccount', 'SuspendAccount', 'UnsuspendAccount', 'TerminateAccount', 'ChangePackage',
          'ListAccounts', 'MetricProvider', 'ClientArea'] as $action) {
    checkModule(is_callable('mediacpcloud_' . $action), "Missing module callback $action");
}

echo "WHMCS module checks passed.\n";
