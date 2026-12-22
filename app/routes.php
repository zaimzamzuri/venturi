<?php
// Every address Venturi answers (modules add their own in boot()).

declare(strict_types=1);

use Venturi\Router as R;
use Venturi\Controllers as C;

$auth = ['auth'];
$admin = ['auth', 'role:admin'];
$owner = ['auth', 'role:owner'];

// ---- Studio: signing in -------------------------------------------------------------------------
R::get('/studio/login', [C\Session::class, 'form']);
R::post('/studio/login', [C\Session::class, 'login'], ['csrf']);
R::get('/studio/login/code', [C\Session::class, 'codeForm']);
R::post('/studio/login/code', [C\Session::class, 'code'], ['csrf']);
R::post('/studio/login/cancel', [C\Session::class, 'cancelCode'], ['csrf']);
R::post('/studio/logout', [C\Session::class, 'logout'], $auth);
R::post('/studio/demo', [C\Session::class, 'demo'], ['csrf']);
if (Venturi\Demo::on()) {
    // The public demo is for people, not search engines.
    R::get('/robots.txt', function () {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nDisallow: /\n";
    });
}

// ---- Studio ---------------------------------------------------------------------------------------
R::get('/studio', [C\Home::class, 'index'], $auth);
R::post('/studio/store/switch', [C\Home::class, 'switchStore'], $auth);
R::get('/studio/search', [C\Home::class, 'search'], $auth);
R::post('/studio/setup/dismiss', [C\Home::class, 'dismissSetup'], $admin);

R::get('/studio/flows', [C\Flows::class, 'index'], $admin);
R::post('/studio/flows', [C\Flows::class, 'create'], $admin);
R::get('/studio/flows/{id}', [C\Flows::class, 'show'], $admin);
R::post('/studio/flows/{id}', [C\Flows::class, 'update'], $admin);
R::post('/studio/flows/{id}/publish', [C\Flows::class, 'publish'], $admin);
R::post('/studio/flows/{id}/pause', [C\Flows::class, 'pause'], $admin);
R::post('/studio/flows/{id}/duplicate', [C\Flows::class, 'duplicate'], $admin);
R::post('/studio/flows/{id}/delete', [C\Flows::class, 'delete'], $admin);
R::post('/studio/flows/{id}/steps', [C\Flows::class, 'addStep'], $admin);
R::post('/studio/steps/{id}', [C\Flows::class, 'updateStep'], $admin);
R::post('/studio/steps/{id}/delete', [C\Flows::class, 'deleteStep'], $admin);
R::post('/studio/steps/{id}/move', [C\Flows::class, 'moveStep'], $admin);
R::post('/studio/steps/{id}/variants', [C\Flows::class, 'addVariant'], $admin);
R::post('/studio/variants/{id}/update', [C\Flows::class, 'updateVariant'], $admin);
R::post('/studio/variants/{id}/delete', [C\Flows::class, 'deleteVariant'], $admin);
R::post('/studio/variants/{id}/winner', [C\Flows::class, 'pickWinner'], $admin);

R::get('/studio/steps/{id}/edit', [C\Editor::class, 'open'], $admin);
R::get('/studio/variants/{id}/doc', [C\Editor::class, 'load'], $admin);
R::post('/studio/variants/{id}/doc', [C\Editor::class, 'save'], $admin);
R::post('/studio/render', [C\Editor::class, 'render'], $admin);
R::post('/studio/theme', [C\Editor::class, 'theme'], $admin);
R::post('/studio/variants/{id}/publish', [C\Editor::class, 'publish'], $admin);
R::get('/studio/variants/{id}/preview', [C\Editor::class, 'preview'], $auth);
R::get('/studio/media', [C\Media::class, 'index'], $admin);
R::post('/studio/media', [C\Media::class, 'upload'], $admin);

R::get('/studio/products', [C\Products::class, 'index'], $admin);
R::get('/studio/products/new', [C\Products::class, 'form'], $admin);
R::post('/studio/products', [C\Products::class, 'save'], $admin);
R::get('/studio/products/{id}', [C\Products::class, 'form'], $admin);
R::post('/studio/products/{id}', [C\Products::class, 'save'], $admin);
R::post('/studio/products/{id}/delete', [C\Products::class, 'delete'], $admin);

R::get('/studio/orders', [C\Orders::class, 'index'], $auth);
R::get('/studio/orders.csv', [C\Orders::class, 'csv'], $auth);
R::get('/studio/orders/{id}', [C\Orders::class, 'show'], $auth);
R::post('/studio/orders/{id}/paid', [C\Orders::class, 'markPaid'], $auth);
R::post('/studio/orders/{id}/fulfil', [C\Orders::class, 'fulfil'], $auth);
R::post('/studio/orders/{id}/cancel', [C\Orders::class, 'cancel'], $auth);
R::post('/studio/orders/{id}/confirmed', [C\Orders::class, 'confirmed'], $auth);
R::post('/studio/orders/{id}/returned', [C\Orders::class, 'returned'], $auth);
R::post('/studio/orders/{id}/refund', [C\Orders::class, 'refund'], $admin);
R::post('/studio/orders/{id}/note', [C\Orders::class, 'note'], $auth);
R::post('/studio/orders/{id}/resend', [C\Orders::class, 'resend'], $auth);

R::get('/studio/subscriptions', [C\Subscriptions::class, 'index'], $auth);
R::get('/studio/subscriptions/{id}', [C\Subscriptions::class, 'show'], $auth);
R::post('/studio/subscriptions/{id}', [C\Subscriptions::class, 'act'], $auth);
R::get('/studio/chat', [C\ChatQuestions::class, 'index'], $admin);
R::post('/studio/chat/{id}', [C\ChatQuestions::class, 'act'], $admin);
R::get('/studio/contacts', [C\Contacts::class, 'index'], $auth);
R::get('/studio/contacts.csv', [C\Contacts::class, 'csv'], $auth);
R::get('/studio/contacts/{id}', [C\Contacts::class, 'show'], $auth);
R::post('/studio/contacts/{id}', [C\Contacts::class, 'update'], $auth);

R::get('/studio/payments', [C\Payments::class, 'index'], $admin);
R::get('/studio/payments/ai', [C\Payments::class, 'ai'], $admin);
R::get('/studio/payments/blueprint.md', [C\Payments::class, 'blueprint'], $admin);
R::get('/studio/payments/{pkg}', [C\Payments::class, 'show'], $admin);
R::post('/studio/payments/{pkg}', [C\Payments::class, 'save'], $admin);
R::get('/studio/modules', [C\Modules::class, 'index'], $admin);
R::get('/studio/modules/{pkg}', [C\Modules::class, 'show'], $admin);
R::post('/studio/modules/{pkg}', [C\Modules::class, 'save'], $admin);
R::post('/studio/packages/upload', [C\Packages::class, 'upload'], $owner);
R::post('/studio/packages/{pkg}/toggle', [C\Packages::class, 'toggle'], $admin);
R::post('/studio/packages/{pkg}/remove', [C\Packages::class, 'remove'], $owner);
R::get('/studio/packages/{pkg}/export', [C\Packages::class, 'export'], $admin);

R::get('/studio/settings', [C\Settings::class, 'store'], $admin);
R::post('/studio/settings', [C\Settings::class, 'saveStore'], $admin);
R::post('/studio/settings/stores', [C\Settings::class, 'createStore'], $owner);
R::post('/studio/settings/stores/{id}/delete', [C\Settings::class, 'deleteStore'], $owner);
R::get('/studio/settings/team', [C\Settings::class, 'team'], $owner);
R::post('/studio/settings/team', [C\Settings::class, 'saveMember'], $owner);
R::post('/studio/settings/team/{id}/remove', [C\Settings::class, 'removeMember'], $owner);
R::post('/studio/settings/team/{id}/two-step-off', [C\Settings::class, 'memberTwoStepOff'], $owner);
R::post('/studio/settings/team-two-step', [C\Settings::class, 'requireTwoStep'], $owner);
R::get('/studio/settings/email', [C\Settings::class, 'email'], $admin);
R::post('/studio/settings/email', [C\Settings::class, 'saveEmail'], $admin);
R::post('/studio/settings/email/test', [C\Settings::class, 'testEmail'], $admin);
R::get('/studio/settings/wording', [C\Settings::class, 'wording'], $admin);
R::post('/studio/settings/wording', [C\Settings::class, 'saveWording'], $admin);
R::get('/studio/settings/code', [C\Settings::class, 'code'], $admin);
R::post('/studio/settings/code', [C\Settings::class, 'saveCode'], $admin);
R::get('/studio/settings/system', [C\Settings::class, 'system'], $admin);
R::post('/studio/settings/system/retry', [C\Settings::class, 'retryJobs'], $admin);
R::post('/studio/settings/system/address', [C\Settings::class, 'saveAddress'], $owner);
R::post('/studio/settings/system/clear', [C\Settings::class, 'clearJobs'], $admin);
R::get('/studio/account', [C\Settings::class, 'account'], $auth);
R::post('/studio/account', [C\Settings::class, 'saveAccount'], $auth);
R::get('/studio/account/two-step', [C\Settings::class, 'twoStep'], $auth);
R::post('/studio/account/two-step', [C\Settings::class, 'twoStepOn'], $auth);
R::post('/studio/account/two-step/off', [C\Settings::class, 'twoStepOff'], $auth);
R::post('/studio/account/two-step/codes', [C\Settings::class, 'twoStepCodes'], $auth);

// ---- Buyers --------------------------------------------------------------------------------------
R::post('/_v/checkout/{step_id}', [C\Checkout::class, 'submit']);
R::post('/_v/coupon/{step_id}', [C\Checkout::class, 'coupon']);
R::get('/_v/pay/{gateway}/return/{code}', [C\Checkout::class, 'paymentReturn']);
R::post('/_v/pay/{gateway}/return/{code}', [C\Checkout::class, 'paymentReturn']);
R::get('/_v/pay/{gateway}/return', [C\Checkout::class, 'paymentReturn']);
R::post('/_v/pay/{gateway}/return', [C\Checkout::class, 'paymentReturn']);
R::get('/_v/pay/{gateway}/notify', [C\Checkout::class, 'paymentNotify']);
R::post('/_v/pay/{gateway}/notify', [C\Checkout::class, 'paymentNotify']);
R::get('/_v/pay/wait/{token}', [C\Checkout::class, 'wait']);
R::get('/_v/pay/{gateway}/form', [C\Checkout::class, 'paymentForm']);
R::get('/_v/font/{name}', [C\Pages::class, 'font']);
R::get('/_v/pay/{gateway}/page', [C\Checkout::class, 'paymentPage']);
R::post('/_v/pay/{gateway}/page', [C\Checkout::class, 'paymentPage']);
R::post('/_v/offer/{step_id}', [C\Checkout::class, 'offer']);
R::post('/_v/optin/{step_id}', [C\Checkout::class, 'optin']);
R::post('/_v/chat/{step_id}', [C\Checkout::class, 'chat']);
R::post('/_v/chat/{step_id}/ai', [C\Checkout::class, 'chatAi']);
R::get('/_v/download/{token}', [C\Checkout::class, 'download']);
R::get('/_v/finish/{token}', [C\Checkout::class, 'finish']);
R::post('/_v/finish/{token}', [C\Checkout::class, 'finishPay']);
R::get('/_v/confirm/{token}', [C\Checkout::class, 'confirmPage']);
R::post('/_v/confirm/{token}', [C\Checkout::class, 'confirmOrder']);
R::get('/_v/account', [C\Account::class, 'show']);
R::post('/_v/account', [C\Account::class, 'sendLink']);
R::get('/_v/account/in/{token}', [C\Account::class, 'linkPage']);
R::post('/_v/account/in/{token}', [C\Account::class, 'signIn']);
R::post('/_v/account/out', [C\Account::class, 'signOut']);
R::get('/_v/subscription/{token}', [C\Account::class, 'subscription']);
R::post('/_v/subscription/{token}', [C\Account::class, 'subscriptionAction']);

R::fallback([new C\Pages(), 'serve']);
