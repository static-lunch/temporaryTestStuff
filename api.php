<?php
/**
 * Braintree Server SDK Demo - PHP Backend Endpoint
 * Hosted at: www.echofivefox.com/integrations/braintree/serversdk/api.php
 * SDK path:  www.echofivefox.com/integrations/braintree/sdk/vendor/autoload.php
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// ─── Load SDK ────────────────────────────────────────────────────────────────
$sdkAutoload = dirname(__DIR__) . '/sdk/vendor/autoload.php';
if (!file_exists($sdkAutoload)) {
    echo json_encode(['success' => false, 'error' => 'SDK autoload not found at: ' . $sdkAutoload]);
    exit();
}
require_once $sdkAutoload;

// ─── Parse Request ───────────────────────────────────────────────────────────
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    echo json_encode(['success' => false, 'error' => 'Invalid JSON input']);
    exit();
}

$action     = $input['action']     ?? '';
$params     = $input['params']     ?? [];
$credentials = $input['credentials'] ?? [];

// ─── Configure Gateway ───────────────────────────────────────────────────────
$defaultCredentials = [
    'environment' => 'sandbox',
    'merchantId'  => 'y7vk4wfrxkhx6fsr',
    'publicKey'   => 'dq6psp8rhhk4pdwj',
    'privateKey'  => '352632f2ddd6ccfee37c60a21ab4971d',
];

$env        = $credentials['environment'] ?? $defaultCredentials['environment'];
$merchantId = $credentials['merchantId']  ?? $defaultCredentials['merchantId'];
$publicKey  = $credentials['publicKey']   ?? $defaultCredentials['publicKey'];
$privateKey = $credentials['privateKey']  ?? $defaultCredentials['privateKey'];

try {
    $gateway = new Braintree\Gateway([
        'environment' => $env,
        'merchantId'  => $merchantId,
        'publicKey'   => $publicKey,
        'privateKey'  => $privateKey,
    ]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Gateway init failed: ' . $e->getMessage()]);
    exit();
}

// ─── Helper: Clean empty strings from nested array ───────────────────────────
function cleanParams(array $arr): array {
    $result = [];
    foreach ($arr as $k => $v) {
        if (is_array($v)) {
            $cleaned = cleanParams($v);
            if (!empty($cleaned)) $result[$k] = $cleaned;
        } elseif ($v !== '' && $v !== null) {
            $result[$k] = $v;
        }
    }
    return $result;
}

// ─── Helper: Serialize result objects recursively ────────────────────────────
function serializeObject($obj, int $depth = 0): mixed {
    if ($depth > 8) return '[max depth]';
    if (is_null($obj))    return null;
    if (is_bool($obj))    return $obj;
    if (is_scalar($obj))  return $obj;
    if ($obj instanceof DateTime) return $obj->format('Y-m-d H:i:s T');

    if (is_array($obj)) {
        $out = [];
        foreach ($obj as $k => $v) {
            $out[$k] = serializeObject($v, $depth + 1);
        }
        return $out;
    }

    if (is_object($obj)) {
        // Braintree Result objects
        if (isset($obj->success)) {
            $out = ['success' => $obj->success];
            if (!$obj->success) {
                if (isset($obj->errors)) {
                    $out['errors'] = serializeValidationErrors($obj->errors);
                }
                if (isset($obj->message)) $out['message'] = $obj->message;
                if (isset($obj->transaction)) $out['transaction'] = serializeObject($obj->transaction, $depth + 1);
            }
            // Attach the main resource
            foreach (['transaction','customer','creditCard','paymentMethod','subscription','plan','clientToken','nonce'] as $prop) {
                if (isset($obj->$prop)) {
                    $out[$prop] = serializeObject($obj->$prop, $depth + 1);
                }
            }
            return $out;
        }

        $out = [];
        try {
            $ref = new ReflectionClass($obj);
            $props = $ref->getProperties(ReflectionProperty::IS_PUBLIC | ReflectionProperty::IS_PROTECTED);
            foreach ($props as $prop) {
                $prop->setAccessible(true);
                $name = $prop->getName();
                // Skip internal/private-ish fields
                if (in_array($name, ['_attributes','gateway','config'])) continue;
                try {
                    $val = $prop->getValue($obj);
                    $out[$name] = serializeObject($val, $depth + 1);
                } catch (Exception $e) {
                    // skip unreadable props
                }
            }
        } catch (Exception $e) {
            $out['_raw'] = (string)$obj;
        }
        return $out ?: ['_class' => get_class($obj)];
    }

    return null;
}

function serializeValidationErrors($errors): array {
    if (!$errors) return [];
    $out = [];
    try {
        foreach ($errors->getAllDeepValidationErrors() as $error) {
            $out[] = [
                'attribute' => $error->attribute,
                'code'      => $error->code,
                'message'   => $error->message,
            ];
        }
    } catch (Exception $e) {
        $out[] = ['message' => (string)$errors];
    }
    return $out;
}

// ─── Dispatch ────────────────────────────────────────────────────────────────
try {
    $response = null;

    switch ($action) {

        // ── Client Token ──────────────────────────────────────────────────
        case 'clientToken.generate':
            $args = cleanParams([
                'customerId' => $params['customerId'] ?? '',
                'version'    => $params['version']    ?? '',
                'merchantAccountId' => $params['merchantAccountId'] ?? '',
            ]);
            $token = $gateway->clientToken()->generate($args);
            $response = ['success' => true, 'clientToken' => $token];
            break;

        // ── Customer ──────────────────────────────────────────────────────
        case 'customer.create':
            $p = cleanParams([
                'id'        => $params['id']        ?? '',
                'firstName' => $params['firstName'] ?? '',
                'lastName'  => $params['lastName']  ?? '',
                'company'   => $params['company']   ?? '',
                'email'     => $params['email']     ?? '',
                'phone'     => $params['phone']     ?? '',
                'fax'       => $params['fax']       ?? '',
                'website'   => $params['website']   ?? '',
                'creditCard' => isset($params['creditCard']) ? cleanParams($params['creditCard']) : [],
            ]);
            $result = $gateway->customer()->create($p);
            $response = serializeObject($result);
            break;

        case 'customer.find':
            $result = $gateway->customer()->find($params['customerId']);
            $response = ['success' => true, 'customer' => serializeObject($result)];
            break;

        case 'customer.update':
            $p = cleanParams([
                'firstName' => $params['firstName'] ?? '',
                'lastName'  => $params['lastName']  ?? '',
                'company'   => $params['company']   ?? '',
                'email'     => $params['email']     ?? '',
                'phone'     => $params['phone']     ?? '',
                'website'   => $params['website']   ?? '',
            ]);
            $result = $gateway->customer()->update($params['customerId'], $p);
            $response = serializeObject($result);
            break;

        case 'customer.delete':
            $gateway->customer()->delete($params['customerId']);
            $response = ['success' => true, 'message' => 'Customer deleted successfully.'];
            break;

        case 'customer.search':
            $searchParams = $params['search'] ?? [];
            $collection = $gateway->customer()->search(function ($search) use ($searchParams) {
                if (!empty($searchParams['email']))     $search->email()->is($searchParams['email']);
                if (!empty($searchParams['firstName'])) $search->firstName()->is($searchParams['firstName']);
                if (!empty($searchParams['lastName']))  $search->lastName()->is($searchParams['lastName']);
                if (!empty($searchParams['id']))        $search->id()->is($searchParams['id']);
                if (!empty($searchParams['company']))   $search->company()->is($searchParams['company']);
                if (!empty($searchParams['phone']))     $search->phone()->is($searchParams['phone']);
            });
            $customers = [];
            $count = 0;
            foreach ($collection as $c) {
                if ($count++ >= 25) break; // cap for display
                $customers[] = serializeObject($c);
            }
            $response = ['success' => true, 'count' => $collection->maximumCount(), 'customers' => $customers];
            break;

        // ── Credit Card ───────────────────────────────────────────────────
        case 'creditCard.create':
            $p = cleanParams([
                'customerId'     => $params['customerId']     ?? '',
                'number'         => $params['number']         ?? '',
                'expirationDate' => $params['expirationDate'] ?? '',
                'cvv'            => $params['cvv']            ?? '',
                'cardholderName' => $params['cardholderName'] ?? '',
                'token'          => $params['token']          ?? '',
                'options'        => cleanParams([
                    'verifyCard'                   => isset($params['verifyCard'])     ? (bool)$params['verifyCard']     : '',
                    'makeDefault'                  => isset($params['makeDefault'])    ? (bool)$params['makeDefault']    : '',
                    'failOnDuplicatePaymentMethod' => isset($params['failOnDuplicate']) ? (bool)$params['failOnDuplicate'] : '',
                ]),
            ]);
            $result = $gateway->creditCard()->create($p);
            $response = serializeObject($result);
            break;

        case 'creditCard.find':
            $result = $gateway->creditCard()->find($params['token']);
            $response = ['success' => true, 'creditCard' => serializeObject($result)];
            break;

        case 'creditCard.update':
            $p = cleanParams([
                'expirationDate' => $params['expirationDate'] ?? '',
                'cardholderName' => $params['cardholderName'] ?? '',
                'cvv'            => $params['cvv']            ?? '',
                'options'        => cleanParams([
                    'verifyCard' => isset($params['verifyCard']) ? (bool)$params['verifyCard'] : '',
                    'makeDefault' => isset($params['makeDefault']) ? (bool)$params['makeDefault'] : '',
                ]),
            ]);
            $result = $gateway->creditCard()->update($params['token'], $p);
            $response = serializeObject($result);
            break;

        case 'creditCard.delete':
            $gateway->creditCard()->delete($params['token']);
            $response = ['success' => true, 'message' => 'Credit card deleted successfully.'];
            break;

        // ── Payment Method ────────────────────────────────────────────────
        case 'paymentMethod.create':
            $p = cleanParams([
                'customerId'         => $params['customerId']         ?? '',
                'paymentMethodNonce' => $params['paymentMethodNonce'] ?? '',
                'token'              => $params['token']              ?? '',
                'options'            => cleanParams([
                    'makeDefault'                  => isset($params['makeDefault'])    ? (bool)$params['makeDefault']    : '',
                    'verifyCard'                   => isset($params['verifyCard'])     ? (bool)$params['verifyCard']     : '',
                    'failOnDuplicatePaymentMethod' => isset($params['failOnDuplicate']) ? (bool)$params['failOnDuplicate'] : '',
                    'storeInVaultOnSuccess'        => isset($params['storeInVaultOnSuccess']) ? (bool)$params['storeInVaultOnSuccess'] : '',
                ]),
            ]);
            $result = $gateway->paymentMethod()->create($p);
            $response = serializeObject($result);
            break;

        case 'paymentMethod.find':
            $result = $gateway->paymentMethod()->find($params['token']);
            $response = ['success' => true, 'paymentMethod' => serializeObject($result)];
            break;

        case 'paymentMethod.update':
            $p = cleanParams([
                'cardholderName'    => $params['cardholderName']    ?? '',
                'expirationDate'    => $params['expirationDate']    ?? '',
                'paymentMethodNonce'=> $params['paymentMethodNonce']?? '',
                'options'           => cleanParams([
                    'makeDefault' => isset($params['makeDefault']) ? (bool)$params['makeDefault'] : '',
                    'verifyCard'  => isset($params['verifyCard'])  ? (bool)$params['verifyCard']  : '',
                ]),
            ]);
            $result = $gateway->paymentMethod()->update($params['token'], $p);
            $response = serializeObject($result);
            break;

        case 'paymentMethod.delete':
            $options = [];
            if (!empty($params['revokeAllGrants'])) $options['revokeAllGrants'] = true;
            $gateway->paymentMethod()->delete($params['token'], $options);
            $response = ['success' => true, 'message' => 'Payment method deleted successfully.'];
            break;

        case 'paymentMethod.grant':
            $options = cleanParams([
                'allowVaulting'    => isset($params['allowVaulting'])    ? (bool)$params['allowVaulting']    : '',
                'includeBillingPostalCode' => isset($params['includeBillingPostalCode']) ? (bool)$params['includeBillingPostalCode'] : '',
            ]);
            $result = $gateway->paymentMethod()->grant($params['token'], $options ?: false);
            $response = ['success' => true, 'nonce' => serializeObject($result)];
            break;

        case 'paymentMethod.revoke':
            $gateway->paymentMethod()->revoke($params['token']);
            $response = ['success' => true, 'message' => 'Payment method grant revoked successfully.'];
            break;

        // ── Transaction ───────────────────────────────────────────────────
        case 'transaction.sale':
            $p = [];
            // Required
            $p['amount'] = $params['amount'] ?? '10.00';

            // Payment source — exactly one required
            if (!empty($params['paymentMethodNonce']))  $p['paymentMethodNonce']  = $params['paymentMethodNonce'];
            if (!empty($params['paymentMethodToken']))  $p['paymentMethodToken']  = $params['paymentMethodToken'];
            if (!empty($params['customerId']))          $p['customerId']          = $params['customerId'];

            // Optional scalars
            if (!empty($params['orderId']))             $p['orderId']             = $params['orderId'];
            if (!empty($params['merchantAccountId']))   $p['merchantAccountId']   = $params['merchantAccountId'];
            if (!empty($params['purchaseOrderNumber'])) $p['purchaseOrderNumber'] = $params['purchaseOrderNumber'];
            if (!empty($params['taxAmount']))           $p['taxAmount']           = $params['taxAmount'];
            if (!empty($params['shippingAmount']))      $p['shippingAmount']      = $params['shippingAmount'];
            if (!empty($params['deviceData']))          $p['deviceData']          = $params['deviceData'];
            if (!empty($params['channel']))             $p['channel']             = $params['channel'];

            // Options
            $options = [];
            if (isset($params['submitForSettlement']))    $options['submitForSettlement']    = (bool)$params['submitForSettlement'];
            if (isset($params['storeInVault']))           $options['storeInVault']           = (bool)$params['storeInVault'];
            if (isset($params['storeInVaultOnSuccess']))  $options['storeInVaultOnSuccess']  = (bool)$params['storeInVaultOnSuccess'];
            if (isset($params['addBillingAddressToPaymentMethod'])) $options['addBillingAddressToPaymentMethod'] = (bool)$params['addBillingAddressToPaymentMethod'];
            if (!empty($options)) $p['options'] = $options;

            // Customer block
            $customer = cleanParams($params['customer'] ?? []);
            if (!empty($customer)) $p['customer'] = $customer;

            // Billing address
            $billing = cleanParams($params['billing'] ?? []);
            if (!empty($billing)) $p['billing'] = $billing;

            // Shipping address
            $shipping = cleanParams($params['shipping'] ?? []);
            if (!empty($shipping)) $p['shipping'] = $shipping;

            // Descriptor
            $descriptor = cleanParams($params['descriptor'] ?? []);
            if (!empty($descriptor)) $p['descriptor'] = $descriptor;

            // Line items
            if (!empty($params['lineItems']) && is_array($params['lineItems'])) {
                $lineItems = [];
                foreach ($params['lineItems'] as $item) {
                    $li = cleanParams($item);
                    if (!empty($li)) $lineItems[] = $li;
                }
                if (!empty($lineItems)) $p['lineItems'] = $lineItems;
            }

            $result = $gateway->transaction()->sale($p);
            $response = serializeObject($result);
            break;

        case 'transaction.find':
            $result = $gateway->transaction()->find($params['transactionId']);
            $response = ['success' => true, 'transaction' => serializeObject($result)];
            break;

        case 'transaction.refund':
            $args = [];
            if (!empty($params['amount'])) $args['amount'] = $params['amount'];
            if (!empty($params['orderId'])) $args['orderId'] = $params['orderId'];
            $result = empty($args)
                ? $gateway->transaction()->refund($params['transactionId'])
                : $gateway->transaction()->refund($params['transactionId'], $args['amount'] ?? null);
            $response = serializeObject($result);
            break;

        case 'transaction.submitForSettlement':
            $amount = !empty($params['amount']) ? $params['amount'] : null;
            $result = $amount
                ? $gateway->transaction()->submitForSettlement($params['transactionId'], $amount)
                : $gateway->transaction()->submitForSettlement($params['transactionId']);
            $response = serializeObject($result);
            break;

        case 'transaction.submitForPartialSettlement':
            $result = $gateway->transaction()->submitForPartialSettlement(
                $params['transactionId'],
                $params['amount']
            );
            $response = serializeObject($result);
            break;

        case 'transaction.adjustAuthorization':
            $result = $gateway->transaction()->adjustAuthorization(
                $params['transactionId'],
                $params['amount']
            );
            $response = serializeObject($result);
            break;

        case 'transaction.search':
            $searchParams = $params['search'] ?? [];
            $collection = $gateway->transaction()->search(function ($search) use ($searchParams) {
                if (!empty($searchParams['id']))              $search->id()->is($searchParams['id']);
                if (!empty($searchParams['status']))         $search->status()->in([$searchParams['status']]);
                if (!empty($searchParams['customerId']))     $search->customerId()->is($searchParams['customerId']);
                if (!empty($searchParams['customerEmail']))  $search->customerEmail()->is($searchParams['customerEmail']);
                if (!empty($searchParams['orderId']))        $search->orderId()->is($searchParams['orderId']);
                if (!empty($searchParams['paymentMethodToken'])) $search->paymentMethodToken()->is($searchParams['paymentMethodToken']);
                if (!empty($searchParams['createdAfter']) && !empty($searchParams['createdBefore'])) {
                    $search->createdAt()->between(
                        new DateTime($searchParams['createdAfter']),
                        new DateTime($searchParams['createdBefore'])
                    );
                } elseif (!empty($searchParams['createdAfter'])) {
                    $search->createdAt()->greaterThanOrEqualTo(new DateTime($searchParams['createdAfter']));
                }
            });
            $transactions = [];
            $count = 0;
            foreach ($collection as $t) {
                if ($count++ >= 25) break;
                $transactions[] = serializeObject($t);
            }
            $response = ['success' => true, 'count' => $collection->maximumCount(), 'transactions' => $transactions];
            break;

        // ── Subscription ──────────────────────────────────────────────────
        case 'subscription.create':
            $p = cleanParams([
                'paymentMethodToken' => $params['paymentMethodToken'] ?? '',
                'planId'             => $params['planId']             ?? '',
                'price'              => $params['price']              ?? '',
                'trialDuration'      => $params['trialDuration']      ?? '',
                'trialDurationUnit'  => $params['trialDurationUnit']  ?? '',
                'trialPeriod'        => isset($params['trialPeriod']) ? (bool)$params['trialPeriod'] : '',
                'numberOfBillingCycles' => $params['numberOfBillingCycles'] ?? '',
                'firstBillingDate'   => $params['firstBillingDate']   ?? '',
                'merchantAccountId'  => $params['merchantAccountId']  ?? '',
                'id'                 => $params['id']                 ?? '',
            ]);
            $result = $gateway->subscription()->create($p);
            $response = serializeObject($result);
            break;

        case 'subscription.find':
            $result = $gateway->subscription()->find($params['subscriptionId']);
            $response = ['success' => true, 'subscription' => serializeObject($result)];
            break;

        case 'subscription.update':
            $p = cleanParams([
                'price'                 => $params['price']                 ?? '',
                'planId'                => $params['planId']                ?? '',
                'numberOfBillingCycles' => $params['numberOfBillingCycles'] ?? '',
                'paymentMethodToken'    => $params['paymentMethodToken']    ?? '',
                'merchantAccountId'     => $params['merchantAccountId']     ?? '',
                'options'               => cleanParams([
                    'prorateCharges'              => isset($params['prorateCharges'])    ? (bool)$params['prorateCharges']    : '',
                    'revertSubscriptionOnProrationFailure' => isset($params['revertOnFailure']) ? (bool)$params['revertOnFailure'] : '',
                ]),
            ]);
            $result = $gateway->subscription()->update($params['subscriptionId'], $p);
            $response = serializeObject($result);
            break;

        case 'subscription.cancel':
            $result = $gateway->subscription()->cancel($params['subscriptionId']);
            $response = serializeObject($result);
            break;

        case 'subscription.retryCharge':
            $args = [$params['subscriptionId']];
            if (!empty($params['amount']))   $args[] = $params['amount'];
            $result = $gateway->subscription()->retryCharge(...$args);
            $response = serializeObject($result);
            break;

        case 'subscription.search':
            $searchParams = $params['search'] ?? [];
            $collection = $gateway->subscription()->search(function ($search) use ($searchParams) {
                if (!empty($searchParams['planId']))   $search->planId()->is($searchParams['planId']);
                if (!empty($searchParams['status']))   $search->status()->in([$searchParams['status']]);
                if (!empty($searchParams['id']))       $search->id()->is($searchParams['id']);
                if (!empty($searchParams['merchantAccountId'])) $search->merchantAccountId()->is($searchParams['merchantAccountId']);
            });
            $subscriptions = [];
            $count = 0;
            foreach ($collection as $s) {
                if ($count++ >= 25) break;
                $subscriptions[] = serializeObject($s);
            }
            $response = ['success' => true, 'count' => $collection->maximumCount(), 'subscriptions' => $subscriptions];
            break;

        // ── Plan ──────────────────────────────────────────────────────────
        case 'plan.all':
            $plans = $gateway->plan()->all();
            $result = [];
            foreach ($plans as $plan) {
                $result[] = serializeObject($plan);
            }
            $response = ['success' => true, 'plans' => $result, 'count' => count($result)];
            break;

        case 'plan.create':
            $p = cleanParams([
                'name'              => $params['name']              ?? '',
                'id'                => $params['id']                ?? '',
                'description'       => $params['description']       ?? '',
                'price'             => $params['price']             ?? '',
                'billingFrequency'  => $params['billingFrequency']  ?? '',
                'billingDayOfMonth' => $params['billingDayOfMonth'] ?? '',
                'currencyIsoCode'   => $params['currencyIsoCode']   ?? '',
                'numberOfBillingCycles' => $params['numberOfBillingCycles'] ?? '',
                'trialPeriod'       => isset($params['trialPeriod']) ? (bool)$params['trialPeriod'] : '',
                'trialDuration'     => $params['trialDuration']     ?? '',
                'trialDurationUnit' => $params['trialDurationUnit'] ?? '',
            ]);
            $result = $gateway->plan()->create($p);
            $response = serializeObject($result);
            break;

        case 'plan.find':
            $result = $gateway->plan()->find($params['planId']);
            $response = ['success' => true, 'plan' => serializeObject($result)];
            break;

        case 'plan.update':
            $p = cleanParams([
                'name'        => $params['name']        ?? '',
                'description' => $params['description'] ?? '',
                'price'       => $params['price']       ?? '',
            ]);
            $result = $gateway->plan()->update($params['planId'], $p);
            $response = serializeObject($result);
            break;

        default:
            $response = ['success' => false, 'error' => 'Unknown action: ' . $action];
    }

} catch (Braintree\Exception\NotFound $e) {
    $response = ['success' => false, 'error' => 'Not Found: ' . $e->getMessage()];
} catch (Braintree\Exception\Authentication $e) {
    $response = ['success' => false, 'error' => 'Authentication failed. Check your API credentials.'];
} catch (Braintree\Exception\Authorization $e) {
    $response = ['success' => false, 'error' => 'Authorization error: ' . $e->getMessage()];
} catch (Braintree\Exception\ServerError $e) {
    $response = ['success' => false, 'error' => 'Braintree server error: ' . $e->getMessage()];
} catch (Braintree\Exception\DownForMaintenance $e) {
    $response = ['success' => false, 'error' => 'Braintree is down for maintenance. Please try again later.'];
} catch (InvalidArgumentException $e) {
    $response = ['success' => false, 'error' => 'Invalid argument: ' . $e->getMessage()];
} catch (Exception $e) {
    $response = ['success' => false, 'error' => get_class($e) . ': ' . $e->getMessage()];
}

echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
