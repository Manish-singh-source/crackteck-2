<?php

use App\Http\Controllers\Auth\SocialController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CompareController;
use App\Http\Controllers\FrontendAuthController;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\FrontendEcommerceController;
use App\Http\Controllers\MyAccountController;
use App\Http\Controllers\OrderSupportController;
use App\Http\Controllers\OrderTrackingController;
use App\Http\Controllers\OrderFeedbackController;
use App\Http\Controllers\RewardController;
use App\Http\Controllers\SubscriberController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Route;

Route::prefix('/website')->group(function () {
    // Login routes
    // Route::get('/register', [FrontendAuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [FrontendAuthController::class, 'register'])->name('frontend.register');

    // Route::get('/login', [FrontendAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [FrontendAuthController::class, 'login'])->name('frontend.login');

    Route::post('/frontend-logout', [FrontendAuthController::class, 'logout'])->name('frontend.logout');

    // Social Login Routes (using Auth\SocialController for customer login)
    Route::get('/auth/redirect/{provider}', [SocialController::class, 'redirectToProvider'])
        ->where('provider', 'google|facebook|github')
        ->name('frontend.auth.redirect');
    Route::get('/auth/callback/{provider}', [SocialController::class, 'handleProviderCallback'])
        ->where('provider', 'google|facebook|github')
        ->name('frontend.auth.callback');

    // Phone OTP Login Route
    Route::post('/login/phone', [FrontendAuthController::class, 'loginWithPhone'])->name('frontend.login.phone');
    Route::post('/login/send-otp', [FrontendAuthController::class, 'sendLoginOtp'])->name('frontend.login.send-otp');
    Route::post('/login/verify-otp', [FrontendAuthController::class, 'verifyLoginOtp'])->name('frontend.login.verify-otp');

    // E-commerce Authentication Routes
    Route::get('/e-commerce/login', [FrontendAuthController::class, 'showEcommerceLogin'])->name('ecommerce.login');
    Route::get('/e-commerce/signup', [FrontendAuthController::class, 'showEcommerceSignup'])->name('ecommerce.signup');
    Route::post('/e-commerce/login', [FrontendAuthController::class, 'ecommerceLogin'])->name('ecommerce.login.post');
    Route::post('/e-commerce/signup', [FrontendAuthController::class, 'ecommerceSignup'])->name('ecommerce.signup.post');

    // Home
    Route::get('/', [FrontendController::class, 'index'])->name('website');
    // Route::get('/', function () {
    //     return view('comming-soon');
    // })->name('website');

    // Shop
    // Route::get('/shop', function () {
    //     return view('frontend/shop');
    // })->name('shop');

    // E-commerce Routes
    Route::get('/e-commerce/shop/{category?}', [FrontendEcommerceController::class, 'shop'])->name('shop');
    Route::get('/e-commerce/product/{id}', [FrontendEcommerceController::class, 'productDetail'])->name('ecommerce.product.detail');
    Route::get('/product-detail/{id}', [FrontendEcommerceController::class, 'productDetail'])->name('product.detail');
    Route::get('/product/get', [FrontendController::class, 'getProduct'])->name('product.get');
    
    // Product Search API Route
    Route::get('/api/search/products', [FrontendEcommerceController::class, 'searchProducts'])->name('api.search.products');

    // Shop Filter API Routes
    Route::get('/api/shop/categories', [FrontendEcommerceController::class, 'getCategories'])->name('shop.categories');
    Route::get('/api/shop/brands', [FrontendEcommerceController::class, 'getBrands'])->name('shop.brands');
    Route::get('/api/shop/filter-products', [FrontendEcommerceController::class, 'filterProducts'])->name('shop.filter');

    // About US
    Route::get('/about-us', function () {
        return view('frontend/about');
    })->name('about');

    // AMC Plans
    Route::get('/amc', [FrontendController::class, 'amcPlans'])->name('amc');
    
    // Remote AMC Plans
    Route::get('/remote-amc', [FrontendController::class, 'remoteAmcPlans'])->name('remote-amc');
    
    // Onsite AMC Plans
    Route::get('/onsite-amc', [FrontendController::class, 'onsiteAmcPlans'])->name('onsite-amc');

    Route::get('/non-amc', function () {
        return view('frontend/non-amc');
    })->name('non-amc');

    // AMC Form API Routes
    Route::get('/api/amc/categories', [FrontendController::class, 'getProductCategories'])->name('amc.categories');
    Route::get('/api/amc/brands', [FrontendController::class, 'getBrands'])->name('amc.brands');
    Route::get('/api/amc/plans', [FrontendController::class, 'getAmcPlansData'])->name('amc.plans');
    Route::post('/api/amc/check-email', [FrontendController::class, 'checkCustomerEmail'])->name('amc.check-email');
    Route::post('/api/amc/get-customer-data', [FrontendController::class, 'getCustomerData'])->name('amc.get-customer-data');
    Route::get('/api/amc/get-device-types', [FrontendController::class, 'getDeviceTypes'])->name('amc.get-device-types');
    Route::post('/api/amc/submit', [FrontendController::class, 'submitAmcRequest'])->name('amc.submit');
    Route::post('/api/amc/remote-payment/verify', [FrontendController::class, 'verifyRemoteAmcPayment'])->name('amc.remote-payment.verify');
    Route::post('/api/non-amc/submit', [FrontendController::class, 'submitNonAmcRequest'])->name('non-amc.submit');

    // Customer Check Login API Route
    Route::get('/api/customer/check-login', [FrontendController::class, 'checkCustomerLogin'])->name('customer.check-login');

    // Contact US
    Route::get('/contact-us', function () {
        return view('frontend/contact');
    })->name('contact');
    Route::post('/contact-us', [FrontendController::class, 'storeContact'])->name('contact.store');

    // Public support page for app-store listings and customer assistance.
    Route::get('/support', function () {
        return view('frontend/contact');
    })->name('support');
    Route::post('/support', [FrontendController::class, 'storeContact'])->name('support.store');

    // AMC
    // Route::get('/amc', function () {
    //     return view('frontend/amc');
    // })->name('amc');

    // AMC Detail
    Route::get('/amc-detail', function () {
        return view('frontend/amc-details');
    })->name('amc-details');

    // Wishlist Routes
    Route::controller(WishlistController::class)->group(function () {
        // Display wishlist page (authentication handled in controller)
        Route::get('/wishlist', 'index')->name('wishlist');

        // AJAX routes for wishlist operations (auth handled in controller)
        Route::post('/wishlist/add', 'store')->name('wishlist.add');
        Route::post('/wishlist/toggle', 'toggleWishlist')->name('wishlist.toggle');
        Route::delete('/wishlist/{id}', 'destroy')->name('wishlist.remove');
        Route::post('/wishlist/{id}/move-to-cart', 'moveToCart')->name('wishlist.move-to-cart');

        // Wishlist count (can be accessed without auth, returns 0 for guests)
        Route::get('/wishlist/count', 'getWishlistCount')->name('wishlist.count');

        // Check wishlist status
        Route::post('/wishlist/check-status', 'checkWishlistStatus')->name('wishlist.check-status');
    });

    // Cart Routes
    Route::controller(CartController::class)->group(function () {
        // Display cart page (requires authentication)
        Route::get('/shop-cart', 'index')->name('shop-cart');

        // AJAX routes for cart operations (auth handled in controller)
        Route::post('/cart/add', 'store')->name('cart.add');
        Route::post('/cart/toggle', 'toggleCart')->name('cart.toggle');
        Route::post('/cart/buy-now', 'buyNow')->name('cart.buy-now');
        Route::put('/cart/update/{id}', 'update')->name('cart.update');
        Route::delete('/cart/remove/{id}', 'destroy')->name('cart.remove');
        Route::get('/cart/data', 'getCartData')->name('cart.data');
        Route::post('/cart/check-status', 'checkCartStatus')->name('cart.check-status');
    });

    // Coupon Application Routes
    Route::controller(App\Http\Controllers\CouponApplicationController::class)->middleware('auth:customer_web')->group(function () {
        Route::post('/cart/apply-coupon', 'applyCoupon')->name('cart.apply-coupon');
        Route::post('/cart/remove-coupon', 'removeCoupon')->name('cart.remove-coupon');
        Route::get('/cart/applied-coupon', 'getAppliedCoupon')->name('cart.applied-coupon');
        Route::post('/cart/validate-coupon', 'validateCoupon')->name('cart.validate-coupon');
    });

    // Cart count route (can be accessed without auth, returns 0 for guests)
    Route::get('/cart/count', [CartController::class, 'getCartCount'])->name('cart.count');

    // Compare Routes
    Route::controller(CompareController::class)->group(function () {
        // Display compare page
        Route::get('/compare', 'index')->name('compare');

        // AJAX routes for compare operations
        Route::post('/compare/add', 'addToCompare')->name('compare.add');
        Route::delete('/compare/remove/{id}', 'removeFromCompare')->name('compare.remove');
        Route::post('/compare/clear', 'clearCompare')->name('compare.clear');
        Route::get('/compare/data', 'getCompareData')->name('compare.data');
        Route::get('/compare/count', 'getCompareCount')->name('compare.count');
        Route::post('/compare/check-status', 'checkCompareStatus')->name('compare.check-status');
    });

    // Terms & Conditions
    Route::get('/t&c', function () {
        return view('frontend/t&c');
    })->name('t&c');

    // Order Terms & Conditions
    Route::get('/order-t-n-c', function () {
        return view('frontend/order-t-n-c');
    })->name('order-t-n-c');

    // Onsite AMC Terms & Conditions
    Route::get('/onsite-amc-t-n-c', function () {
        return view('frontend/onsite-amc-t-n-c');
    })->name('onsite-amc-t-n-c');

    // Remote AMC Terms & Conditions
    Route::get('/remote-amc-t-n-c', function () {
        return view('frontend/remote-amc-t-n-c');
    })->name('remote-amc-t-n-c');

    // Shipping Information
    Route::get('/shipping-info', function () {
        return view('frontend/shipping-info');
    })->name('shipping-info');

    // Refund & Cancellation Policy
    Route::get('/refund-cancellation-policy', function () {
        return view('frontend/refund-cancellation-policy');
    })->name('refund-cancellation-policy');

    // Return Policy
    Route::get('/return-policy', function () {
        return view('frontend/return-policy');
    })->name('return-policy');

    // Privacy Policy
    Route::get('/privacy-policy', function () {
        return view('frontend/privacy');
    })->name('privacy');

    // Public Google Play account-deletion request page for customer accounts.
    Route::view('/delete-account', 'frontend.delete-account')->name('delete-account');

    // FAQ
    Route::get('/faq', function () {
        return view('frontend/faq');
    })->name('faq');

    // Checkout Routes
    Route::controller(CheckoutController::class)->group(function () {
        // Display checkout page (requires authentication)
        Route::get('/checkout', 'index')->name('checkout');

        // AJAX routes for checkout operations (require authentication)
        Route::middleware('auth:customer_web')->group(function () {
            Route::post('/checkout/place-order', 'store')->name('checkout.store');
            Route::post('/checkout/orders/{order}/razorpay', 'createRazorpayOrder')->name('checkout.razorpay.order');
            Route::post('/checkout/razorpay/verify', 'verifyRazorpayPayment')->name('checkout.razorpay.verify');
            Route::get('/checkout/addresses', 'getUserAddresses')->name('checkout.addresses');
            Route::post('/checkout/save-address', 'saveAddress')->name('checkout.save-address');
        });

        // Order details page (requires authentication)
        Route::get('/order-details/{orderNumber}', 'orderDetails')->name('order-details')->middleware('auth:customer_web');
        Route::get('/order-details/{orderNumber}/invoice', 'downloadInvoice')->name('order-details.invoice')->middleware('auth:customer_web');
    });

    // Reward Routes
    Route::controller(RewardController::class)->group(function () {
        // Check order eligibility (AJAX)
        Route::post('/reward/check-order-eligibility', 'checkOrderEligibility')->name('reward.check-order-eligibility')->middleware('auth:customer_web');

        // Check service eligibility (AJAX)
        Route::post('/reward/check-service-eligibility', 'checkServiceEligibility')->name('reward.check-service-eligibility')->middleware('auth:customer_web');

        // Claim order reward (AJAX)
        Route::post('/reward/claim-order', 'claimOrderReward')->name('reward.claim-order')->middleware('auth:customer_web');

        // Claim service reward (AJAX)
        Route::post('/reward/claim-service', 'claimServiceReward')->name('reward.claim-service')->middleware('auth:customer_web');

        // Get order reward details (AJAX)
        Route::post('/reward/order-details', 'getOrderReward')->name('reward.order-details')->middleware('auth:customer_web');

        // Get service reward details (AJAX)
        Route::post('/reward/service-details', 'getServiceReward')->name('reward.service-details')->middleware('auth:customer_web');
    });

    // Product Detail
    Route::get('/product-detail', function () {
        return view('frontend/product-detail');
    })->name('product-detail');

    // Track Your Order Routes
    Route::controller(OrderTrackingController::class)->group(function () {
        Route::get('/track-your-order', 'index')->name('track-your-order');
        Route::post('/track-your-order/search', 'searchOrder')->name('track-order.search');
    });

    // My Account order
    Route::get('/my-account-orders', [CheckoutController::class, 'myAccountOrders'])
        ->name('my-account-orders');

    // My Account Address
    Route::get('/my-account-address', [MyAccountController::class, 'addresses'])
        ->name('my-account-address');

    // My Account Address AJAX Routes
        Route::post('/my-account/address', [MyAccountController::class, 'storeAddress'])->name('my-account.address.store');
        Route::get('/my-account/address/{id}', [MyAccountController::class, 'getAddress'])->name('my-account.address.get');
        Route::put('/my-account/address/{id}', [MyAccountController::class, 'updateAddress'])->name('my-account.address.update');
        Route::delete('/my-account/address/{id}', [MyAccountController::class, 'deleteAddress'])->name('my-account.address.delete');

        // Profile update route
        Route::put('/my-account/profile', [MyAccountController::class, 'updateProfile'])->name('my-account.profile.update');

        // Password update route
        Route::put('/my-account/password', [MyAccountController::class, 'updatePassword'])->name('my-account.password.update');

    // My Account Edit
    Route::get('/my-account-edit', [MyAccountController::class, 'accountDetails'])
        ->name('my-account-edit');

    // My Account Password
    Route::get('/my-account-password', [MyAccountController::class, 'changePassword'])
        ->name('my-account-password');

    // My Account AMC
    Route::get('/my-account-amc', [MyAccountController::class, 'amcServices'])
        ->name('my-account-amc');

    // My Account Warranty & Claim Time
    Route::get('/my-account-warranty', [MyAccountController::class, 'warranties'])
        ->name('my-account-warranty');

    // My Account AMC Service Details
    Route::get('/my-account-amc/{id}', [MyAccountController::class, 'viewAmcService'])
        ->name('my-account-amc.view');
    Route::get('/my-account-amc/{id}/barcode-lookup', [MyAccountController::class, 'lookupAmcProductByBarcode'])
        ->name('my-account-amc.barcode-lookup');

    // My Account AMC
    Route::get('/my-account-ticket', [MyAccountController::class, 'ticket'])
        ->name('my-account-ticket');

    // Store AMC Ticket
    // My Account Services (quick service, installation, repairing, AMC)
    Route::get('/my-account-services', [\App\Http\Controllers\MyAccountServiceRequestController::class, 'index'])
        ->name('my-account-services');

    // Customer approvals on service requests (spare part, device pickup, repair estimate)
    Route::post('/my-account/service-parts/{id}/decision', [\App\Http\Controllers\MyAccountServiceRequestController::class, 'decidePart'])
        ->name('my-account.service-part.decision');
    Route::post('/my-account/service-pickups/{id}/decision', [\App\Http\Controllers\MyAccountServiceRequestController::class, 'decidePickup'])
        ->name('my-account.service-pickup.decision');
    Route::post('/my-account/repair-estimates/{id}/decision', [\App\Http\Controllers\MyAccountServiceRequestController::class, 'decideEstimate'])
        ->name('my-account.repair-estimate.decision');

    Route::post('/my-account-amc/ticket', [MyAccountController::class, 'storeAmcTicket'])
        ->name('my-account-amc.ticket.store');

    // My Account Non-AMC
    Route::get('/my-account-non-amc', [MyAccountController::class, 'nonAmcServices'])
        ->name('my-account-non-amc')->middleware('auth:customer_web');

    // My Account Quotations
    Route::get('/my-account-quotations', [MyAccountController::class, 'quotations'])
        ->name('my-account-quotations');
    Route::get('/my-account-quotations/{id}', [MyAccountController::class, 'viewQuotation'])
        ->name('my-account-quotations.view');
    Route::post('/my-account-quotations/{id}/approve', [MyAccountController::class, 'approveQuotation'])
        ->name('my-account-quotations.approve');
    Route::post('/my-account-quotations/{id}/reject', [MyAccountController::class, 'rejectQuotation'])
        ->name('my-account-quotations.reject');
    Route::post('/my-account-quotations/{id}/message', [MyAccountController::class, 'storeQuotationMessage'])
        ->name('my-account-quotations.message');
    Route::get('/my-account-quotations/{id}/download-pdf', [MyAccountController::class, 'downloadQuotationPdf'])
        ->name('my-account-quotations.pdf');
    Route::get('/my-account-quotations/{id}/barcodes/pdf', [MyAccountController::class, 'downloadBarcodesPdf'])
        ->name('my-account-quotations.barcodes.pdf');
    Route::get('/my-account-quotations/{id}/barcodes/word', [MyAccountController::class, 'downloadBarcodesWord'])
        ->name('my-account-quotations.barcodes.word');
    Route::get('/my-account-quotations/{id}/products/{productId}/download-barcode', [MyAccountController::class, 'downloadProductBarcode'])
        ->name('my-account-quotations.product.barcode.download');

    // My Account
    Route::get('/my-account', [MyAccountController::class, 'dashboard'])
        ->name('my-account');

    // 404
    // Route::get('/404', function () {
    //     return view('frontend/404');
    // })->name('404');

    // Order Details route is now handled by CheckoutController

    Route::fallback(function () {
        return view('frontend/404');
    });

    Route::controller(SubscriberController::class)->group(function () {
        Route::post('/newsletter/subscribe', 'subscribe')->name('newsletter.subscribe');
    });

    // Product Deal
    Route::get('/product-deals', [FrontendEcommerceController::class, 'productDeals'])->name('ecommerce-product-detail');

    // Order Feedback Routes
    Route::controller(OrderFeedbackController::class)->group(function () {
        // Submit feedback for order product (requires authentication)
        Route::middleware('auth:customer_web')->group(function () {
            Route::post('/order-feedback/store', 'store')->name('order-feedback.store');
            Route::post('/order-feedback/check', 'checkFeedbackExists')->name('order-feedback.check');
        });
        
        // Get product feedback (public)
        Route::get('/product-feedback/{productId}', 'getProductFeedback')->name('product-feedback.get');
    });

    // Collections Routes
    Route::get('/collections/{id}', [FrontendController::class, 'collectionDetails'])->name('collection.details');
    Route::controller(OrderSupportController::class)->group(function () {
        Route::middleware('auth:customer_web')->group(function () {
            Route::post('/order/cancel', 'cancelOrder')->name('order.cancel');
            Route::post('/order/return', 'returnOrder')->name('order.return');
            Route::post('/order/replacement/start', 'startReplacement')->name('order.replacement.start');
            Route::get('/order/replacement/compare/{productId}', 'replacementCompare')->name('order.replacement.compare');
            Route::post('/order/replacement/submit', 'submitReplacement')->name('order.replacement.submit');
        });

        Route::middleware('signed')->group(function () {
            Route::get('/order/refund-bank-details/{order}/{context}', 'refundBankDetailsForm')->name('order.refund-bank-details.form');
            Route::post('/order/refund-bank-details/{order}/{context}', 'refundBankDetailsStore')->name('order.refund-bank-details.store');
        });
    });
});

// Public root alias for App Store support links.
Route::get('/support', function () {
    return view('frontend/contact');
})->name('support.public');
Route::post('/support', [FrontendController::class, 'storeContact'])->name('support.public.store');


