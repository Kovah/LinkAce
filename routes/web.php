<?php

use App\Http\Controllers\Admin\ApiTokenController as AdminApiTokenController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\SystemSettingsController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\App\ApiTokenController;
use App\Http\Controllers\App\BookmarkletController;
use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\ExportController;
use App\Http\Controllers\App\FeedController;
use App\Http\Controllers\App\ImportController;
use App\Http\Controllers\App\SearchController;
use App\Http\Controllers\App\TrashController;
use App\Http\Controllers\App\UserSettingsController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\FetchController;
use App\Http\Controllers\FrontController;
use App\Http\Controllers\Guest\FeedController as GuestFeedController;
use App\Http\Controllers\Guest\LinkController as GuestLinkController;
use App\Http\Controllers\Guest\ListController as GuestListController;
use App\Http\Controllers\Guest\SearchController as GuestSearchController;
use App\Http\Controllers\Guest\TagController as GuestTagController;
use App\Http\Controllers\Guest\UserController as GuestUserController;
use App\Http\Controllers\Models\BulkEditController;
use App\Http\Controllers\Models\LinkController;
use App\Http\Controllers\Models\ListController;
use App\Http\Controllers\Models\NoteController;
use App\Http\Controllers\Models\TagController;
use App\Http\Controllers\Models\UserController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\Setup\AccountController;
use App\Http\Controllers\Setup\DatabaseController;
use App\Http\Controllers\Setup\MetaController;
use App\Http\Controllers\Setup\RequirementsController;
use App\Http\Controllers\SocialiteController;
use App\Http\Middleware\SettingsMiddleware;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession as SanctumAuthenticateSession;
use Rap2hpoutre\LaravelLogViewer\LogViewerController;

// Frontpage
Route::get('/', FrontController::class)->name('front');
Route::get('/_health', fn() => 'Ok')->withoutMiddleware(SettingsMiddleware::class);

// Setup routes
Route::prefix('setup')->group(function () {
    Route::get('start', [MetaController::class, 'welcome'])
        ->name('setup.welcome');
    Route::get('requirements', [RequirementsController::class, 'index'])
        ->name('setup.requirements');
    Route::get('database', [DatabaseController::class, 'index'])
        ->name('setup.database');
    Route::post('database', [DatabaseController::class, 'configure'])
        ->name('setup.save-database');
    Route::get('account', [AccountController::class, 'index'])
        ->name('setup.account');
    Route::post('account', [AccountController::class, 'register'])
        ->name('setup.save-account');
    Route::get('complete', [MetaController::class, 'complete'])
        ->name('setup.complete');
});

// Bookmarklet routes
// The controller handles guests itself, but sessions must still end after password changes
Route::prefix('bookmarklet')->middleware('auth.session')->group(function () {
    Route::get('add', [BookmarkletController::class, 'getLinkAddForm'])->name('bookmarklet-add');
    Route::get('show', [BookmarkletController::class, 'getCompleteView'])->name('bookmarklet-complete');
    Route::get('login', [BookmarkletController::class, 'getLoginForm'])->name('bookmarklet-login');
});

Route::get('contact', ContactController::class)->name('contact');

Route::get('cron/{token}', CronController::class)->name('cron');

Route::get('auth/accept-invite', [RegistrationController::class, 'acceptInvitation'])
    ->name('auth.accept-invite');
Route::post('auth/register', [RegistrationController::class, 'register'])
    ->name('auth.register');

Route::get('/auth/sso/{provider}/redirect', [SocialiteController::class, 'redirect'])->name('auth.sso.redirect');
Route::any('/auth/sso/{provider}/callback', [SocialiteController::class, 'callback'])->name('auth.sso.callback');

// Feeds accept API tokens and sessions. Sanctum's session check ends sessions after password changes but ignores tokens
Route::group(['middleware' => ['auth:sanctum', SanctumAuthenticateSession::class]], function () {
    Route::get('links/feed', [FeedController::class, 'links'])->name('links.feed');
    Route::get('lists/feed', [FeedController::class, 'lists'])->name('lists.feed');
    Route::get('lists/{list}/feed', [FeedController::class, 'listLinks'])->name('lists.links.feed');
    Route::get('tags/feed', [FeedController::class, 'tags'])->name('tags.feed');
    Route::get('tags/{tag}/feed', [FeedController::class, 'tagLinks'])->name('tags.links.feed');
});

// Model routes
Route::group(['middleware' => ['auth', 'auth.session']], function () {
    Route::get('dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::resource('links', LinkController::class)->where(['link' => '[0-9]+']);
    Route::resource('lists', ListController::class)->where(['list' => '[0-9]+']);
    Route::resource('tags', TagController::class)->where(['tag' => '[0-9]+']);
    Route::resource('notes', NoteController::class)->except(['index', 'show', 'create']);

    Route::post('bulk-edit', [BulkEditController::class, 'form'])
        ->name('bulk-edit.form');
    Route::post('bulk-edit/update-links', [BulkEditController::class, 'updateLinks'])
        ->name('bulk-edit.update-links');
    Route::post('bulk-edit/update-lists', [BulkEditController::class, 'updateLists'])
        ->name('bulk-edit.update-lists');
    Route::post('bulk-edit/update-tags', [BulkEditController::class, 'updateTags'])
        ->name('bulk-edit.update-tags');
    Route::post('bulk-edit/delete', [BulkEditController::class, 'delete'])
        ->name('bulk-edit.delete');

    Route::get('users/{user:name}', [UserController::class, 'show'])->name('users.show');

    Route::post('links/toggle-check/{link}', [LinkController::class, 'updateCheckToggle'])
        ->name('links.toggle-check');
    Route::post('links/mark-working/{link}', [LinkController::class, 'markWorking'])
        ->name('links.mark-working');

    Route::get('search', [SearchController::class, 'search'])
        ->name('get-search');

    Route::get('import', [ImportController::class, 'form'])
        ->name('import-form');
    Route::get('import/queue', [ImportController::class, 'queue'])
        ->name('import-queue');
    Route::post('import', [ImportController::class, 'doImport'])
        ->name('do-import');

    Route::get('export', [ExportController::class, 'getExport'])
        ->name('get-export');
    Route::post('export/html', [ExportController::class, 'doHtmlExport'])
        ->name('do-html-export');
    Route::post('export/csv', [ExportController::class, 'doCsvExport'])
        ->name('do-csv-export');

    Route::get('trash', [TrashController::class, 'index'])
        ->name('get-trash');
    Route::post('trash/clear', [TrashController::class, 'clearTrash'])
        ->name('clear-trash');
    Route::post('trash/restore', [TrashController::class, 'restoreEntry'])
        ->name('trash-restore');

    Route::get('settings', [UserSettingsController::class, 'getUserSettings'])
        ->name('get-usersettings');
    Route::post('settings/account', [UserSettingsController::class, 'saveAccountSettings'])
        ->name('save-settings-account');
    Route::post('settings/app', [UserSettingsController::class, 'saveAppSettings'])
        ->name('save-settings-app');
    Route::post('settings/change-password', [UserSettingsController::class, 'changeUserPassword'])
        ->name('change-user-password');
    Route::post('settings/recovery-codes', [UserSettingsController::class, 'getRecoveryCodes'])
        ->middleware('throttle:6,1')
        ->name('get-recovery-codes');

    Route::resource('settings/api-tokens', ApiTokenController::class)
        ->only(['index', 'store', 'destroy']);

    Route::post('fetch/tags', [FetchController::class, 'getTags'])
        ->name('fetch-tags');
    Route::post('fetch/lists', [FetchController::class, 'getLists'])
        ->name('fetch-lists');
    Route::post('fetch/existing-links', [FetchController::class, 'searchExistingUrls'])
        ->name('fetch-existing-links');
    Route::post('fetch/keywords-for-url', [FetchController::class, 'htmlKeywordsFromUrl'])
        ->name('fetch-keywords-for-url');
    Route::get('fetch/update-check', [FetchController::class, 'checkForUpdates'])
        ->name('fetch-update-check');
});

Route::group(['middleware' => ['auth', 'auth.session', 'role:admin']], function () {
    Route::get('settings/system', [SystemSettingsController::class, 'index'])
        ->name('get-systemsettings');
    Route::post('settings/system', [SystemSettingsController::class, 'update'])
        ->name('save-settings-system');
    Route::post('settings/system/guest', [SystemSettingsController::class, 'updateGuest'])
        ->name('save-settings-guest');
    Route::post('settings/generate-cron-token', [SystemSettingsController::class, 'generateCronToken'])
        ->name('generate-cron-token');
    Route::post('settings/system/reindex-search', [SystemSettingsController::class, 'reindexSearch'])
        ->name('reindex-search');

    Route::get('system/users', [UserManagementController::class, 'index'])->name('system.users');
    Route::get('system/users/{user}', [UserManagementController::class, 'show'])
        ->name('system.users.show')->withTrashed();
    Route::get('system/users/{user}/edit', [UserManagementController::class, 'edit'])
        ->name('system.users.edit')->withTrashed();
    Route::patch('system/users/{user}', [UserManagementController::class, 'update'])
        ->name('system.users.update')->withTrashed();
    Route::patch('system/users/{user}/block', [UserManagementController::class, 'blockUser'])
        ->name('system.users.block')->withTrashed();
    Route::patch('system/users/{user}/unblock', [UserManagementController::class, 'unblockUser'])
        ->name('system.users.unblock')->withTrashed();
    Route::delete('system/users/{user}/delete', [UserManagementController::class, 'deleteUser'])
        ->name('system.users.delete')->withTrashed();
    Route::patch('system/users/{user}/restore', [UserManagementController::class, 'restoreUser'])
        ->name('system.users.restore')->withTrashed();

    Route::post('system/users/invite', [UserManagementController::class, 'inviteUser'])->name('system.users.invite');
    Route::delete('system/users/invite/{invitation}', [UserManagementController::class, 'deleteInvitation'])
        ->name('system.users.invite-delete');

    Route::resource('system/api-tokens', AdminApiTokenController::class)
        ->names([
            'index' => 'system.api-tokens.index',
            'show' => 'system.api-tokens.show',
            'store' => 'system.api-tokens.store',
            'destroy' => 'system.api-tokens.destroy',
        ])
        ->only(['index', 'show', 'store', 'destroy']);

    Route::get('system/logs', [LogViewerController::class, 'index'])->name('system-logs');
    Route::get('system/audit', AuditController::class)->name('system-audit');
});

// Guest access routes
Route::prefix('guest')->middleware(['guestaccess', 'throttle:guest'])->group(function () {

    Route::get('search', [GuestSearchController::class, 'search'])
        ->name('guest.search');

    Route::get('links/feed', [GuestFeedController::class, 'links'])->name('guest.links.feed');
    Route::get('lists/feed', [GuestFeedController::class, 'lists'])->name('guest.lists.feed');
    Route::get('lists/{list}/feed', [GuestFeedController::class, 'listLinks'])->name('guest.lists.links.feed');
    Route::get('tags/feed', [GuestFeedController::class, 'tags'])->name('guest.tags.feed');
    Route::get('tags/{tag}/feed', [GuestFeedController::class, 'tagLinks'])->name('guest.tags.links.feed');

    Route::get('users/{user:name}', [GuestUserController::class, 'show'])->name('guest.users.show');

    Route::resource('links', GuestLinkController::class)
        ->only(['index'])
        ->names([
            'index' => 'guest.links.index',
        ]);

    Route::resource('lists', GuestListController::class)
        ->only(['index', 'show'])
        ->names([
            'index' => 'guest.lists.index',
            'show' => 'guest.lists.show',
        ]);

    Route::resource('tags', GuestTagController::class)
        ->only(['index', 'show'])
        ->names([
            'index' => 'guest.tags.index',
            'show' => 'guest.tags.show',
        ]);
});
