<?php
declare(strict_types=1);

/** GET (list or ?id=), POST (create), PATCH ?id= (update), DELETE ?id=. */

require dirname(__DIR__, 2) . '/includes/bootstrap.php';

use ManasFresh\Core\Validator;
use ManasFresh\Http\Api;
use ManasFresh\Http\ApiContext;
use ManasFresh\Services\Address;

Api::run(['methods' => ['GET', 'POST', 'PATCH', 'DELETE'], 'auth' => true], static function (ApiContext $c): array {
    $uid = (int) $c->user()['id'];
    $q = $c->query(['id']);
    $id = null;
    if (isset($q['id'])) {
        $v = new Validator($q);
        $id = $v->int('id', 1, PHP_INT_MAX);
        $v->throwIfErrors();
    }
    switch ($c->method) {
        case 'GET':
            return $id ? Address::format(Address::get($uid, $id)) : ['items' => Address::list($uid)];
        case 'POST':
            $c->status = 201;
            $c->message = 'Address saved.';
            return Address::create($uid, $c->body(Address::FIELDS));
        case 'PATCH':
            if (!$id) {
                throw \ManasFresh\Core\ApiException::validation(['id' => 'Address id is required.']);
            }
            $c->message = 'Address updated.';
            return Address::update($uid, $id, $c->body(Address::FIELDS));
        default:
            if (!$id) {
                throw \ManasFresh\Core\ApiException::validation(['id' => 'Address id is required.']);
            }
            Address::delete($uid, $id);
            $c->message = 'Address deleted.';
            return ['items' => Address::list($uid)];
    }
});
