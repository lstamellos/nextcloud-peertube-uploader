<?php

$loader = require __DIR__ . '/../vendor/autoload.php';
// το πακέτο nextcloud/ocp δεν δηλώνει autoload: αντιστοίχιση OCP\ στο vendor
$loader->addPsr4('OCP\\', __DIR__ . '/../vendor/nextcloud/ocp/OCP');
$loader->addPsr4('NCU\\', __DIR__ . '/../vendor/nextcloud/ocp/NCU');
// Το OCP\Files\IRootFolder επεκτείνει interface του πυρήνα που δεν περιλαμβάνεται στο nextcloud/ocp.
eval('namespace OC\Hooks; interface Emitter {}');
