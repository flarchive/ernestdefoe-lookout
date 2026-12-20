<?php

declare(strict_types=1);

use Flarum\Database\Migration;
use Flarum\Group\Group;

// Every registered member may use Lookout. "Lookout staff" (monitors on our own sites, no plan
// limits) is granted to nobody: the admin gives it to a group on the Permissions page.
return Migration::addPermissions([
    'ernestdefoe-lookout.use' => Group::MEMBER_ID,
]);
