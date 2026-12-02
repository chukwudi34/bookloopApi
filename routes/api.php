<?php

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\V1\Admin\AdminCatalogueController;
use App\Http\Controllers\Api\V1\Admin\AdminDashboardController;
use App\Http\Controllers\Api\V1\Admin\AdminOrderController;
use App\Http\Controllers\Api\V1\Admin\AdminPaymentController;
use App\Http\Controllers\Api\V1\Admin\AdminSchoolController;
use App\Http\Controllers\Api\V1\Admin\AdminSettingController;
use App\Http\Controllers\Api\V1\Admin\AdminUserController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\BooklistController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\CatalogueController;
use App\Http\Controllers\Api\V1\ChildController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\DonationController;
use App\Http\Controllers\Api\V1\ExchangeController;
use App\Http\Controllers\Api\V1\ListingController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OwnedBookController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaystackWebhookController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\SchoolController;
use App\Http\Controllers\Api\V1\SellerOrderController;
use App\Http\Controllers\Api\V1\TextbookSuggestionController;
use App\Http\Controllers\Api\V1\WishlistController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class);

// Paystack signs the raw body; this route must stay outside auth and CSRF.
Route::post('/v1/payments/webhook', PaystackWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('payments.webhook');

Route::prefix('v1')->group(function (): void {
    Route::middleware('throttle:30,1')->group(function (): void {
        Route::post('auth/register', [AuthController::class, 'register'])->name('auth.register');
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
        Route::post('auth/forgot-password', [PasswordResetController::class, 'sendLink'])->name('auth.password.email');
        Route::post('auth/reset-password', [PasswordResetController::class, 'reset'])->name('auth.password.reset');
    });

    Route::get('auth/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware('signed')
        ->name('verification.verify');

    // Public catalogue and marketplace browsing.
    Route::get('schools', [SchoolController::class, 'index'])->name('schools.index');
    Route::get('schools/{school}', [SchoolController::class, 'show'])->name('schools.show');

    Route::get('catalogue/class-levels', [CatalogueController::class, 'classLevels'])->name('catalogue.class-levels');
    Route::get('catalogue/subjects', [CatalogueController::class, 'subjects'])->name('catalogue.subjects');
    Route::get('catalogue/sessions', [CatalogueController::class, 'sessions'])->name('catalogue.sessions');
    Route::get('catalogue/textbooks', [CatalogueController::class, 'textbooks'])->name('catalogue.textbooks');
    Route::get('catalogue/textbooks/{textbook}', [CatalogueController::class, 'showTextbook'])->name('catalogue.textbooks.show');
    Route::get('catalogue/isbn/{isbn}', [CatalogueController::class, 'byIsbn'])->name('catalogue.isbn');

    Route::get('listings', [ListingController::class, 'index'])->name('listings.index');
    Route::get('listings/{listing}', [ListingController::class, 'show'])->name('listings.show');

    Route::get('booklists', [BooklistController::class, 'index'])->name('booklists.index');
    Route::get('booklists/{booklist}', [BooklistController::class, 'show'])->name('booklists.show');
    Route::get('booklists/{booklist}/availability', [BooklistController::class, 'availability'])->name('booklists.availability');
    Route::get('booklists/{booklist}/matches', [BooklistController::class, 'matches'])->name('booklists.matches');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/email/verify-code', [EmailVerificationController::class, 'verifyCode'])
            ->middleware('throttle:10,1')
            ->name('verification.code');
        Route::post('auth/email/verification-notification', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:6,1')
            ->name('verification.send');

        Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('profile/avatar', [ProfileController::class, 'avatar'])->name('profile.avatar');
        Route::get('users/{user}', [ProfileController::class, 'publicProfile'])->name('users.show');

        Route::get('children', [ChildController::class, 'index'])->name('children.index');
        Route::post('children', [ChildController::class, 'store'])->name('children.store');
        Route::put('children/{child}', [ChildController::class, 'update'])->name('children.update');
        Route::delete('children/{child}', [ChildController::class, 'destroy'])->name('children.destroy');

        Route::get('wishlist', [WishlistController::class, 'index'])->name('wishlist.index');
        Route::post('wishlist/{listing}', [WishlistController::class, 'store'])->name('wishlist.store');
        Route::delete('wishlist/{listing}', [WishlistController::class, 'destroy'])->name('wishlist.destroy');

        Route::get('my/listings', [ListingController::class, 'mine'])->name('listings.mine');
        Route::post('listings', [ListingController::class, 'store'])->name('listings.store');
        Route::put('listings/{listing}', [ListingController::class, 'update'])->name('listings.update');
        Route::delete('listings/{listing}', [ListingController::class, 'destroy'])->name('listings.destroy');
        Route::post('listings/{listing}/images', [ListingController::class, 'uploadImages'])->name('listings.images');
        Route::post('listings/{listing}/pause', [ListingController::class, 'pause'])->name('listings.pause');
        Route::post('listings/{listing}/activate', [ListingController::class, 'activate'])->name('listings.activate');
        Route::post('listings/{listing}/reserve', [ListingController::class, 'reserve'])->name('listings.reserve');

        Route::get('cart', [CartController::class, 'show'])->name('cart.show');
        Route::post('cart/items', [CartController::class, 'store'])->name('cart.items.store');
        Route::patch('cart/items/{listing}', [CartController::class, 'update'])->name('cart.items.update');
        Route::delete('cart/items/{listing}', [CartController::class, 'destroy'])->name('cart.items.destroy');
        Route::delete('cart', [CartController::class, 'clear'])->name('cart.clear');

        Route::get('checkout/summary', [OrderController::class, 'summary'])->name('checkout.summary');
        Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::get('orders/{order}/status', [OrderController::class, 'status'])->name('orders.status');
        Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
        Route::post('orders/{order}/confirm-delivery', [OrderController::class, 'confirmDelivery'])->name('orders.confirm-delivery');

        Route::get('seller/orders', [SellerOrderController::class, 'index'])->name('seller.orders.index');
        Route::get('seller/earnings', [SellerOrderController::class, 'earnings'])->name('seller.earnings');
        Route::post('seller/orders/{order}/resend-code', [SellerOrderController::class, 'resendCode'])
            ->middleware('throttle:6,1')
            ->name('seller.orders.resend-code');

        Route::post('payments/initialize', [PaymentController::class, 'initialize'])->name('payments.initialize');
        Route::post('payments/verify', [PaymentController::class, 'verify'])->name('payments.verify');
        Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
        Route::post('payments/{payment}/refund', [PaymentController::class, 'refund'])->name('payments.refund');

        Route::get('my-books', [OwnedBookController::class, 'index'])->name('my-books.index');
        Route::post('my-books', [OwnedBookController::class, 'store'])->name('my-books.store');
        Route::patch('my-books/{ownedBook}', [OwnedBookController::class, 'update'])->name('my-books.update');
        Route::post('my-books/{ownedBook}/ready-for-reuse', [OwnedBookController::class, 'readyForReuse'])->name('my-books.ready');
        Route::post('my-books/{ownedBook}/list', [OwnedBookController::class, 'listForSale'])->name('my-books.list');

        Route::get('exchanges', [ExchangeController::class, 'index'])->name('exchanges.index');
        Route::post('exchanges', [ExchangeController::class, 'store'])->name('exchanges.store');
        Route::get('exchanges/{exchange}', [ExchangeController::class, 'show'])->name('exchanges.show');
        Route::post('exchanges/{exchange}/respond', [ExchangeController::class, 'respond'])->name('exchanges.respond');
        Route::post('exchanges/{exchange}/complete', [ExchangeController::class, 'complete'])->name('exchanges.complete');

        Route::get('donations', [DonationController::class, 'index'])->name('donations.index');
        Route::post('donations', [DonationController::class, 'store'])->name('donations.store');
        Route::get('donations/{donation}', [DonationController::class, 'show'])->name('donations.show');
        Route::post('donations/{donation}/confirm-receipt', [DonationController::class, 'confirmReceipt'])->name('donations.confirm');

        Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');
        Route::post('conversations', [ConversationController::class, 'store'])->name('conversations.store');
        Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->name('conversations.show');
        Route::post('conversations/{conversation}/messages', [ConversationController::class, 'sendMessage'])->name('conversations.messages.store');
        Route::post('conversations/{conversation}/read', [ConversationController::class, 'markRead'])->name('conversations.read');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::post('notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
        Route::get('notification-preferences', [NotificationController::class, 'preferences'])->name('notifications.preferences');
        Route::put('notification-preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.preferences.update');

        Route::post('textbook-suggestions', [TextbookSuggestionController::class, 'store'])->name('textbook-suggestions.store');
        Route::post('reviews', [ReviewController::class, 'store'])->name('reviews.store');

        Route::prefix('admin')->middleware('admin')->group(function (): void {
            Route::get('stats', [AdminDashboardController::class, 'stats'])->name('admin.stats');
            Route::get('reports/overview', [AdminDashboardController::class, 'reports'])->name('admin.reports');

            Route::get('users', [AdminUserController::class, 'index'])->name('admin.users.index');
            Route::get('users/{user}', [AdminUserController::class, 'show'])->name('admin.users.show');
            Route::patch('users/{user}', [AdminUserController::class, 'update'])->name('admin.users.update');

            Route::apiResource('schools', AdminSchoolController::class)->except(['create', 'edit']);
            Route::post('class-levels', [AdminCatalogueController::class, 'storeClassLevel'])->name('admin.class-levels.store');
            Route::post('subjects', [AdminCatalogueController::class, 'storeSubject'])->name('admin.subjects.store');
            Route::post('sessions', [AdminCatalogueController::class, 'storeSession'])->name('admin.sessions.store');
            Route::post('textbooks', [AdminCatalogueController::class, 'storeTextbook'])->name('admin.textbooks.store');
            Route::put('textbooks/{textbook}', [AdminCatalogueController::class, 'updateTextbook'])->name('admin.textbooks.update');
            Route::delete('textbooks/{textbook}', [AdminCatalogueController::class, 'destroyTextbook'])->name('admin.textbooks.destroy');
            Route::get('textbook-suggestions', [AdminCatalogueController::class, 'suggestions'])->name('admin.textbook-suggestions.index');
            Route::patch('textbook-suggestions/{textbookSuggestion}', [AdminCatalogueController::class, 'reviewSuggestion'])->name('admin.textbook-suggestions.update');

            Route::get('listings', [AdminOrderController::class, 'listings'])->name('admin.listings.index');
            Route::patch('listings/{listing}/status', [AdminOrderController::class, 'updateListingStatus'])->name('admin.listings.status');
            Route::get('orders', [AdminOrderController::class, 'orders'])->name('admin.orders.index');
            Route::get('orders/{order}', [AdminOrderController::class, 'showOrder'])->name('admin.orders.show');

            Route::get('payments', [AdminPaymentController::class, 'payments'])->name('admin.payments.index');
            Route::get('refunds', [AdminPaymentController::class, 'refunds'])->name('admin.refunds.index');
            Route::post('refunds/{refund}/approve', [AdminPaymentController::class, 'approveRefund'])->name('admin.refunds.approve');
            Route::post('refunds/{refund}/reject', [AdminPaymentController::class, 'rejectRefund'])->name('admin.refunds.reject');
            Route::get('settlements', [AdminPaymentController::class, 'settlements'])->name('admin.settlements.index');
            Route::get('payouts', [AdminPaymentController::class, 'payouts'])->name('admin.payouts.index');
            Route::post('payouts', [AdminPaymentController::class, 'storePayout'])->name('admin.payouts.store');
            Route::post('payouts/{payout}/complete', [AdminPaymentController::class, 'completePayout'])->name('admin.payouts.complete');

            Route::get('settings', [AdminSettingController::class, 'index'])->name('admin.settings.index');
            Route::put('settings', [AdminSettingController::class, 'update'])->name('admin.settings.update');
        });
    });
});
