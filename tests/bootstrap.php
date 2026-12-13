<?php
/**
 * Test runner bootstrap.
 *
 * Add additional configuration/setup your application needs when running
 * unit tests in this file.
 */

use Cake\Core\Configure;
use Cake\TestSuite\ConnectionHelper;
use Cake\TestSuite\TestEmailTransport;

define('PHPUNIT_RUNNING', true);

require dirname(__DIR__) . '/vendor/autoload.php';

require dirname(__DIR__) . '/config/bootstrap.php';

$_SERVER['PHP_SELF'] = '/';

// Point app code at the test database. Without this, tests read and write the development database.
ConnectionHelper::addTestAliases();

TestEmailTransport::replaceAllTransports();

// Keep tests from sending requests to Google. Tests of Google Maps features set a key and mock the responses.
Configure::write('googleMapsApiKey', null);
