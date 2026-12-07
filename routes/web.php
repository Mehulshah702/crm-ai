<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SuperAdmin\DashboardController as SuperAdminDashboardController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ProductApiSourceController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductVariableDefaultController;
use App\Http\Controllers\Admin\ContactController;
use App\Http\Controllers\Admin\ContactImportController;
use App\Http\Controllers\Admin\GoogleDriveController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\SuperAdmin\CompanyController;
use App\Http\Controllers\Admin\PipelineController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\SuperAdmin\ProfileController as SuperAdminProfileController;
use App\Http\Controllers\Admin\FollowUpController;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\DataSourceController;
use App\Http\Controllers\Admin\ListSourceController;
use App\Http\Controllers\Admin\ContactTypeController;
use App\Http\Controllers\Admin\TransportController;
use App\Http\Controllers\Admin\FormulaController;
use App\Http\Controllers\Admin\StageChangeRuleController;
use App\Http\Controllers\Admin\WhatsappApiTemplateController;
use App\Http\Controllers\Admin\WhatsappReplyAutomationController;
use App\Http\Controllers\Admin\TagController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\CallOutcomeTypeController;
use App\Http\Controllers\Admin\ConnectWebsiteController;
use App\Http\Controllers\Admin\WhatsAppAccountController;
use App\Http\Controllers\Admin\TeamNoteController;
use App\Http\Controllers\Admin\TipController;
use App\Http\Controllers\Admin\SmsTemplateController;
use App\Http\Controllers\Admin\BulkActionController;
use App\Http\Controllers\Admin\NotificationController;


/* |-------------------------------------------------------------------------- | Web Routes |-------------------------------------------------------------------------- | | Here is where you can register web routes for your application. These | routes are loaded by the RouteServiceProvider and all of them will | be assigned to the "web" middleware group. Make something great! | */

Route::get('/', function () {
    return view('welcome');
});

Route::get('/privacy-policy', function () {
    return view('legal.privacy-policy');
})->name('legal.privacy-policy');

Route::get('/terms-of-service', function () {
    return view('legal.terms-of-service');
})->name('legal.terms-of-service');

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\GoogleLoginController;

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('login', [LoginController::class, 'login']);
    Route::get('auth/google/redirect', [GoogleLoginController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('auth/google/callback', [GoogleLoginController::class, 'callback'])->name('auth.google.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('return-to-superadmin', [LoginController::class, 'returnToSuperAdmin'])->name('return-to-superadmin');
    // SetuCRM Helper as this employee (header button), through a short-lived signed link.
    Route::get('helper/open', \App\Http\Controllers\Admin\HelperLinkController::class)->name('helper.open');
});

Route::middleware(['auth', 'superadmin'])->prefix('superadmin')->name('superadmin.')->group(function () {
    Route::get('/dashboard', [SuperAdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('company/{id}/login-as', [CompanyController::class, 'loginAs'])->name('company.login-as');
    // Deleting a company: request (type DELETE) → backup + warning email → review & approve → final delete.
    Route::post('company/{company}/delete-request', [\App\Http\Controllers\SuperAdmin\CompanyDeletionController::class, 'store'])->name('company-deletions.store');
    Route::get('company-deletions/{deletion}', [\App\Http\Controllers\SuperAdmin\CompanyDeletionController::class, 'show'])->name('company-deletions.show');
    Route::post('company-deletions/{deletion}/approve', [\App\Http\Controllers\SuperAdmin\CompanyDeletionController::class, 'approve'])->name('company-deletions.approve');
    Route::post('company-deletions/{deletion}/cancel', [\App\Http\Controllers\SuperAdmin\CompanyDeletionController::class, 'cancel'])->name('company-deletions.cancel');
    Route::post('company-deletions/{deletion}/resend', [\App\Http\Controllers\SuperAdmin\CompanyDeletionController::class, 'resend'])->name('company-deletions.resend');
    Route::get('company-deletions/{deletion}/backup', [\App\Http\Controllers\SuperAdmin\CompanyDeletionController::class, 'download'])->name('company-deletions.backup');
    Route::post('company-deletions/{deletion}/final-delete', [\App\Http\Controllers\SuperAdmin\CompanyDeletionController::class, 'finalDelete'])->name('company-deletions.final');
    Route::resource('company', CompanyController::class);
    // Bulk gate: webhook delivery, bulk lane and rate limits per company, and each company's switches.
    // Transaction log: every request in and call out. Super admin only (this group's middleware).
    Route::get('transaction-logs', [\App\TransactionLog\Http\TransactionLogController::class, 'index'])->name('transaction-logs.index');
    Route::get('transaction-logs/export', [\App\TransactionLog\Http\TransactionLogController::class, 'export'])->name('transaction-logs.export');
    Route::get('transaction-logs/{id}', [\App\TransactionLog\Http\TransactionLogController::class, 'show'])->whereNumber('id')->name('transaction-logs.show');
    Route::get('delivery-health', [\App\BulkGate\Http\DeliveryHealthController::class, 'index'])->name('delivery-health.index');
    Route::get('delivery-health/{company}', [\App\BulkGate\Http\DeliveryHealthController::class, 'edit'])->whereNumber('company')->name('delivery-health.company');
    Route::post('delivery-health/{company}', [\App\BulkGate\Http\DeliveryHealthController::class, 'update'])->whereNumber('company')->name('delivery-health.update');
    // SetuCRM Helper: where new companies/employees are pushed, and "send all" (App\Services\Helper\HelperSync).
    Route::get('helper-sync', [\App\Http\Controllers\SuperAdmin\HelperSyncController::class, 'index'])->name('helper-sync.index');
    Route::post('helper-sync/settings', [\App\Http\Controllers\SuperAdmin\HelperSyncController::class, 'settings'])->name('helper-sync.settings');
    Route::post('helper-sync/all', [\App\Http\Controllers\SuperAdmin\HelperSyncController::class, 'syncAll'])->name('helper-sync.all');
    Route::post('helper-sync/company/{company}', [\App\Http\Controllers\SuperAdmin\HelperSyncController::class, 'syncCompany'])->whereNumber('company')->name('helper-sync.company');
    Route::get('/profile', [SuperAdminProfileController::class, 'index'])->name('profile.index');
    Route::post('/profile/update', [SuperAdminProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile/pic', [SuperAdminProfileController::class, 'deletePic'])->name('profile.pic.delete');
    Route::get('/logout', [LoginController::class, 'logout'])->name('logout');
});

Route::middleware(['auth', 'admin'])->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

    // Category
    Route::resource('category', CategoryController::class);

    // Product
    // Sync endpoints sit before the resource so "product/api-sources" is not
    // read as a product id.
    Route::post('product/sync', [ProductApiSourceController::class, 'syncAll'])->name('product.sync');
    Route::post('product/api-sources', [ProductApiSourceController::class, 'store'])->name('product.api-sources.store');
    Route::post('product/api-sources/{source}/sync', [ProductApiSourceController::class, 'sync'])->name('product.api-sources.sync');
    Route::delete('product/api-sources/{source}', [ProductApiSourceController::class, 'destroy'])->name('product.api-sources.destroy');
    Route::post('product/variable-defaults', [ProductVariableDefaultController::class, 'update'])->name('product.variable-defaults.update');
    Route::resource('product', ProductController::class);

    // Role Management
    Route::resource('roles', RoleController::class);

    // Users
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users/store', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::post('/users/{user}/update', [UserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}/delete', [UserController::class, 'destroy'])->name('users.destroy');

    // In-app notifications (navbar bell). Channel-agnostic; WhatsApp replies
    // are the first producer. Access is gated inside the controller.
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    // Lead ids with an unread WhatsApp reply — polled by the pipeline board to
    // live-highlight cards without a page reload.
    Route::get('/notifications/whatsapp-unread-leads', [NotificationController::class, 'whatsappUnreadLeads'])->name('notifications.wa_unread_leads');
    // ...and the same for the Messenger (SMS) tab's unread replies
    Route::get('/notifications/sms-unread-leads', [NotificationController::class, 'smsUnreadLeads'])->name('notifications.sms_unread_leads');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read_all');

    // The SMS tab of a lead: its conversation and a box to text the customer (the SMS belong to Setu-SMS; see docs/setu-sms.md)
    Route::get('/setusms/lead/{lead}/messages', [\App\Http\Controllers\Admin\LeadSmsController::class, 'messages'])->whereNumber('lead')->name('setusms.lead.messages');
    Route::post('/setusms/lead/{lead}/send', [\App\Http\Controllers\Admin\LeadSmsController::class, 'send'])->whereNumber('lead')->name('setusms.lead.send');
    Route::get('/setusms/lead/{lead}/badge', [\App\Http\Controllers\Admin\LeadSmsController::class, 'badge'])->whereNumber('lead')->name('setusms.lead.badge');
    Route::get('/setusms/lead/{lead}/templates', [\App\Http\Controllers\Admin\LeadSmsController::class, 'templates'])->whereNumber('lead')->name('setusms.lead.templates');
    Route::get('/setusms/lead/{lead}/ai', [\App\Http\Controllers\Admin\LeadSmsController::class, 'ai'])->whereNumber('lead')->name('setusms.lead.ai');
    Route::post('/setusms/lead/{lead}/draft', [\App\Http\Controllers\Admin\LeadSmsController::class, 'draft'])->whereNumber('lead')->middleware('throttle:20,1')->name('setusms.lead.draft');
    // Setu-SMS page in SetuCRM: link status, AI replies by SMS, the company's Setu-SMS templates (read-only). Separate from MSG91's SMS Templates page.
    Route::get('/setusms/settings', [\App\Http\Controllers\Admin\SetuSmsSettingsController::class, 'index'])->name('setusms.settings');
    Route::post('/setusms/settings/ai', [\App\Http\Controllers\Admin\SetuSmsSettingsController::class, 'saveAi'])->name('setusms.settings.ai');

    // Pipelines
    Route::get('/pipelines', [PipelineController::class, 'index'])->name('pipelines.index');
    // Export the filtered pipeline list (lead ids collected client-side) to CSV/Excel.
    Route::post('/pipelines/export', [PipelineController::class, 'export'])->name('pipelines.export');
    // Paged lead reads: the board loads a column at a time, the list view pages
    // through its DataTable, and lead-ids resolves a "select all" / filtered
    // export across the whole result set rather than the drawn page.
    Route::get('/pipelines/{pipeline}/board-columns', [PipelineController::class, 'boardColumns'])->name('pipelines.board_columns');
    Route::get('/pipelines/{pipeline}/board-leads', [PipelineController::class, 'boardLeads'])->name('pipelines.board_leads');
    Route::get('/pipelines/{pipeline}/list-leads', [PipelineController::class, 'listLeads'])->name('pipelines.list_leads');
    Route::get('/pipelines/{pipeline}/lead-ids', [PipelineController::class, 'leadIds'])->name('pipelines.lead_ids');
    // Leads with new activity since the board was drawn: their cards move to the top of their stage.
    Route::get('/pipelines/{pipeline}/recent-activity', [PipelineController::class, 'recentActivity'])->name('pipelines.recent_activity');
    Route::get('/automation-overview', [PipelineController::class, 'automationOverview'])->name('automation-overview.index');
    Route::post('/pipelines', [PipelineController::class, 'store'])->name('pipelines.store');
    Route::put('/pipelines/{pipeline}', [PipelineController::class, 'update'])->name('pipelines.update');
    Route::put('/pipelines/{pipeline}/responsibles', [PipelineController::class, 'updateResponsibles'])->name('pipelines.update_responsibles');
    // Vacation mode — freeze a sub-pipeline's follow-up work while its team is away.
    Route::get('/pipelines/{pipeline}/vacation', [PipelineController::class, 'vacationPreview'])->name('pipelines.vacation_preview');
    Route::put('/pipelines/{pipeline}/vacation', [PipelineController::class, 'toggleVacation'])->name('pipelines.toggle_vacation');
    Route::delete('/pipelines/{pipeline}', [PipelineController::class, 'destroy'])->name('pipelines.destroy');
    Route::post('/pipelines/{pipeline}/stages', [PipelineController::class, 'updateStages'])->name('pipelines.update_stages');
    Route::get('/stages/{stage}/settings', [PipelineController::class, 'getStageSettings'])->name('stages.settings');
    Route::post('/stages/{stage}/settings', [PipelineController::class, 'saveStageSettings'])->name('stages.save_settings')->middleware('bulkgate.bulk');
    Route::delete('/stages/{stage}/followup/{type}', [PipelineController::class, 'removeStageFollowup'])->name('stages.remove_followup')->middleware('bulkgate.bulk');

    // Stage Tips
    Route::get('/stages/{stage}/tips', [TipController::class, 'index'])->name('stages.tips.index');
    Route::post('/stages/{stage}/tips', [TipController::class, 'store'])->name('stages.tips.store');
    Route::put('/tips/{tip}', [TipController::class, 'update'])->name('tips.update');
    Route::delete('/tips/{tip}', [TipController::class, 'destroy'])->name('tips.destroy');

    // Leads
    Route::post('/leads', [LeadController::class, 'store'])->name('leads.store');
    Route::post('/leads/bulk-action', [LeadController::class, 'bulkAction'])->name('leads.bulk_action')->middleware('bulkgate.bulk');
    Route::get('/leads/contact-search', [LeadController::class, 'searchContact'])->name('leads.contact_search');
    Route::get('/leads/contact-ajax-search', [LeadController::class, 'ajaxSearchContact'])->name('leads.ajax_search_contact');
    Route::get('/leads/company-search', [LeadController::class, 'searchCompany'])->name('leads.company_search');
    Route::get('/leads/today-reminders', [LeadController::class, 'todayReminders'])->name('leads.today-reminders');
    Route::get('/leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
    Route::get('/leads/{lead}/logs', [LeadController::class, 'getLogs'])->name('leads.logs');
    Route::get('/leads/{lead}/whatsapp-messages', [LeadController::class, 'whatsappMessages'])->name('leads.whatsapp_messages');
    // Free-form chat reply, allowed only inside the 24-hour WhatsApp session window.
    Route::post('/leads/{lead}/whatsapp-messages', [LeadController::class, 'sendWhatsappMessage'])->name('leads.whatsapp_messages.send');
    Route::put('/leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
    Route::patch('/leads/{lead}/stage', [LeadController::class, 'updateStage'])->name('leads.update_stage');
    Route::patch('/leads/{lead}/shift-priority', [LeadController::class, 'shiftPriority'])->name('leads.shift_priority');
    Route::delete('/leads/{lead}', [LeadController::class, 'destroy'])->name('leads.destroy');
    Route::post('/leads/{lead}/note', [LeadController::class, 'storeNote'])->name('leads.note');
    Route::get('/leads/{lead}/notes', [LeadController::class, 'getNotes'])->name('leads.notes');
    Route::put('/leads/{lead}/notes/{note}', [LeadController::class, 'updateNote'])->name('leads.note_update');
    Route::put('/leads/{lead}/logs/{log}', [LeadController::class, 'updateLog'])->name('leads.log_update');
    Route::delete('/leads/{lead}/logs/{log}', [LeadController::class, 'deleteLog'])->name('leads.log_delete');
    Route::post('/leads/{lead}/call-report', [LeadController::class, 'submitCallReport'])->name('leads.call_report');
    // Unified lead reports — followup outcomes and standalone ones together.
    Route::get('/leads/{lead}/reports', [LeadController::class, 'getReports'])->name('leads.reports.index');
    Route::post('/leads/{lead}/reports', [LeadController::class, 'storeReport'])->name('leads.reports.store');
    Route::get('/leads/{lead}/reminders', [LeadController::class, 'getReminders'])->name('leads.reminders.index');
    Route::patch('/leads/{lead}/reminders/{reminder}/done', [LeadController::class, 'markReminderDone'])->name('leads.reminders.done');
    Route::delete('/leads/{lead}/reminders/{reminder}', [LeadController::class, 'destroyReminder'])->name('leads.reminders.destroy');
    Route::get('/leads/{lead}/orders', [LeadController::class, 'getOrders'])->name('leads.orders.index');
    Route::post('/leads/{lead}/orders', [LeadController::class, 'storeOrder'])->name('leads.orders.store');
    Route::delete('/leads/{lead}/orders/{order}', [LeadController::class, 'destroyOrder'])->name('leads.orders.destroy');
    // Extra lead-panel tabs: AI Lead Card, Summary, Call Record.
    Route::get('/leads/{lead}/ai-card', [\App\Http\Controllers\Admin\LeadInsightController::class, 'aiCard'])->name('leads.ai_card');
    Route::post('/leads/{lead}/ai-card', [\App\Http\Controllers\Admin\LeadInsightController::class, 'storeAiCard'])->name('leads.ai_card.store');
    Route::put('/leads/{lead}/ai-card/{note}', [\App\Http\Controllers\Admin\LeadInsightController::class, 'updateAiCard'])->name('leads.ai_card.update');
    Route::delete('/leads/{lead}/ai-card/{note}', [\App\Http\Controllers\Admin\LeadInsightController::class, 'destroyAiCard'])->name('leads.ai_card.destroy');
    Route::post('/leads/{lead}/summary-note', [\App\Http\Controllers\Admin\LeadInsightController::class, 'storeSummaryNote'])->name('leads.summary_note.store');
    Route::put('/leads/{lead}/summary-note/{note}', [\App\Http\Controllers\Admin\LeadInsightController::class, 'updateSummaryNote'])->name('leads.summary_note.update');
    Route::delete('/leads/{lead}/summary-note/{note}', [\App\Http\Controllers\Admin\LeadInsightController::class, 'destroySummaryNote'])->name('leads.summary_note.destroy');
    Route::get('/leads/{lead}/summary', [\App\Http\Controllers\Admin\LeadInsightController::class, 'summary'])->name('leads.summary');
    Route::get('/leads/{lead}/call-records', [\App\Http\Controllers\Admin\LeadInsightController::class, 'callRecords'])->name('leads.call_records');
    // The lead panel's AI on/off switch.
    Route::patch('/leads/{lead}/ai', [\App\Http\Controllers\Admin\LeadInsightController::class, 'setAi'])->name('leads.ai');
    // Move a lead to another pipeline (and a stage of it).
    Route::patch('/leads/{lead}/transfer', [LeadController::class, 'transferPipeline'])->name('leads.transfer');

    // Profile
    Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
    Route::post('/profile/update', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile/pic', [ProfileController::class, 'deletePic'])->name('profile.pic.delete');

    // Contacts
    Route::get('/contacts-check-phone', [ContactController::class, 'checkPhoneDuplicate'])->name('contact.check_phone');
    // Export the filtered contact list (ids collected client-side) to CSV/Excel.
    Route::post('/contacts/export', [ContactController::class, 'export'])->name('contact.export');
    // Delete the rows ticked on the contact list. Declared before the resource
    // routes so DELETE contacts/{contact} does not take "bulk-delete" as an id.
    Route::delete('/contacts/bulk-delete', [ContactController::class, 'bulkDestroy'])->name('contact.bulk_destroy')->middleware('bulkgate.bulk');
    // Bulk import from a sheet shaped like the contact export, with a one-click undo.
    Route::get('/contacts/import/sample', [ContactImportController::class, 'sample'])->name('contact.import.sample');
    Route::post('/contacts/import/preview', [ContactImportController::class, 'preview'])->name('contact.import.preview');
    Route::post('/contacts/import', [ContactImportController::class, 'store'])->name('contact.import.store');
    Route::post('/contacts/import/revert', [ContactImportController::class, 'revert'])->name('contact.import.revert')->middleware('bulkgate.bulk');
    // Connect Google Drive: browse+pick a Google Sheet via the Picker, map its
    // columns once, then auto-import new rows on a schedule (sync:google-drive-sheets).
    Route::get('/contacts/google-drive/connect', [GoogleDriveController::class, 'connect'])->name('contact.google-drive.connect');
    Route::get('/contacts/google-drive/callback', [GoogleDriveController::class, 'callback'])->name('contact.google-drive.callback');
    Route::post('/contacts/google-drive/disconnect', [GoogleDriveController::class, 'disconnect'])->name('contact.google-drive.disconnect');
    Route::get('/contacts/google-drive/picker-token', [GoogleDriveController::class, 'pickerToken'])->name('contact.google-drive.picker-token');
    Route::get('/contacts/google-drive/sheets/{spreadsheetId}/tabs', [GoogleDriveController::class, 'tabs'])->name('contact.google-drive.tabs');
    Route::get('/contacts/google-drive/sheets/{spreadsheetId}/preview', [GoogleDriveController::class, 'preview'])->name('contact.google-drive.preview');
    Route::post('/contacts/google-drive/sheets', [GoogleDriveController::class, 'store'])->name('contact.google-drive.store');
    Route::post('/contacts/google-drive/sheets/{sheetImport}/sync', [GoogleDriveController::class, 'syncNow'])->name('contact.google-drive.sync');
    Route::patch('/contacts/google-drive/sheets/{sheetImport}/toggle', [GoogleDriveController::class, 'toggleSheet'])->name('contact.google-drive.toggle');
    Route::delete('/contacts/google-drive/sheets/{sheetImport}', [GoogleDriveController::class, 'destroySheet'])->name('contact.google-drive.destroy');
    Route::resource('contacts', ContactController::class)->names('contact');
    Route::post('/contacts/{contact}/notes', [ContactController::class, 'storeNote'])->name('contact.notes.store');
    Route::get('/contacts/{contact}/notes', [ContactController::class, 'getNotes'])->name('contact.notes.index');
    Route::put('/contacts/{contact}/notes/{note}', [ContactController::class, 'updateNote'])->name('contact.notes.update');
    Route::get('/contact-form-settings', [ContactController::class, 'formSettings'])->name('contact.form-settings');
    Route::post('/contact-form-settings', [ContactController::class, 'updateFormSettings'])->name('contact.form-settings.update');

    // SMS Templates (CRUD)
    Route::get('/sms-templates', [SmsTemplateController::class, 'index'])->name('sms-template.index');
    Route::get('/sms-templates/create', [SmsTemplateController::class, 'create'])->name('sms-template.create');
    Route::post('/sms-templates', [SmsTemplateController::class, 'store'])->name('sms-template.store');
    Route::get('/sms-templates/{template}/edit', [SmsTemplateController::class, 'edit'])->name('sms-template.edit');
    Route::put('/sms-templates/{template}', [SmsTemplateController::class, 'update'])->name('sms-template.update');
    Route::delete('/sms-templates/{template}', [SmsTemplateController::class, 'destroy'])->name('sms-template.destroy');

    // SMS Providers (CRUD)
    Route::get('/sms-providers', [SmsTemplateController::class, 'providerIndex'])->name('sms-provider.index');
    Route::get('/sms-providers/create', [SmsTemplateController::class, 'providerCreate'])->name('sms-provider.create');
    Route::post('/sms-providers', [SmsTemplateController::class, 'providerStore'])->name('sms-provider.store');
    Route::get('/sms-providers/{provider}/edit', [SmsTemplateController::class, 'providerEdit'])->name('sms-provider.edit');
    Route::put('/sms-providers/{provider}', [SmsTemplateController::class, 'providerUpdate'])->name('sms-provider.update');
    Route::delete('/sms-providers/{provider}', [SmsTemplateController::class, 'providerDestroy'])->name('sms-provider.destroy');

    // Sources (CRUD)
    Route::resource('sources', ListSourceController::class);
    Route::post('/sources/ajax', [ListSourceController::class, 'storeAjax'])->name('sources.store_ajax');

    // Data Source Workspace
    Route::get('/datasource', [DataSourceController::class, 'index'])->name('datasource.index');
    // Paged data for the board ("Load more" per column) and the server-side list view.
    Route::get('/datasource/board', [DataSourceController::class, 'boardColumn'])->name('datasource.board');
    Route::get('/datasource/list', [DataSourceController::class, 'listContacts'])->name('datasource.list');
    // Export the data-source list (search + filters, or explicit ids) to CSV/Excel.
    Route::post('/datasource/export', [DataSourceController::class, 'export'])->name('datasource.export');
    Route::patch('/datasource/contacts/{contact}/move', [DataSourceController::class, 'moveContact'])->name('datasource.move_contact');
    Route::delete('/datasource/contacts/bulk-delete', [DataSourceController::class, 'bulkDelete'])->name('datasource.bulk_delete')->middleware('bulkgate.bulk');
    Route::post('/datasource/contacts/bulk-convert', [DataSourceController::class, 'bulkConvertToLead'])->name('datasource.bulk_convert_to_lead')->middleware('bulkgate.bulk');
    Route::post('/datasource/contacts/{contact}/convert', [DataSourceController::class, 'convertToLead'])->name('datasource.convert_to_lead');
    Route::get('/datasource/contacts/{contact}', [DataSourceController::class, 'showContact'])->name('datasource.show_contact');
    // Open a Data Source contact as a full lead (timeline, notes, WhatsApp, …).
    Route::post('/datasource/contacts/{contact}/lead', [DataSourceController::class, 'openAsLead'])->name('datasource.open_as_lead');
    Route::get('/datasource/pipelines/{pipeline}', [DataSourceController::class, 'getPipeline'])->name('datasource.get_pipeline');
    Route::post('/datasource/pipelines/{pipeline}/update', [DataSourceController::class, 'updatePipeline'])->name('datasource.update_pipeline');
    Route::get('/datasource/stages/{stage}/connection', [DataSourceController::class, 'getConnection'])->name('datasource.get_connection');
    Route::post('/datasource/stages/{stage}/connection', [DataSourceController::class, 'updateConnection'])->name('datasource.update_connection');

    // Contact Types
    Route::resource('contact-types', ContactTypeController::class)->names('contact-types');
    Route::post('/contact-types/ajax', [ContactTypeController::class, 'storeAjax'])->name('contact-types.store_ajax');

    // Transports
    Route::resource('transports', TransportController::class)->names('transports');
    Route::post('/transports/ajax', [TransportController::class, 'storeAjax'])->name('transports.store_ajax');


    // Brandings
    Route::resource('brandings', BrandingController::class)->names('brandings');
    Route::post('/brandings/ajax', [BrandingController::class, 'storeAjax'])->name('brandings.store_ajax');

    // Follow-ups
    Route::get('/followups/today', [FollowUpController::class, 'todayFollowups'])->name('followup.today');
    Route::get('/followup-scheduled', [FollowUpController::class, 'getLeadFeed'])->name('followup.scheduled');
    Route::get('/followup-type', [FollowUpController::class, 'type'])->name('followup.type')->middleware('call-followup-pages');
    Route::get('/followup-type/create', [FollowUpController::class, 'type_create'])->name('followup.type.create')->middleware('call-followup-pages');
    Route::post('/followup-type/store', [FollowUpController::class, 'type_store'])->name('followup.type.store')->middleware('call-followup-pages');
    Route::get('/followup-type/{type}/edit', [FollowUpController::class, 'type_edit'])->name('followup.type.edit')->middleware('call-followup-pages');
    Route::post('/followup-type/{type}/update', [FollowUpController::class, 'type_update'])->name('followup.type.update')->middleware('call-followup-pages');
    Route::delete('/followup-type/{type}/delete', [FollowUpController::class, 'type_destroy'])->name('followup.type.destroy')->middleware('call-followup-pages');
    Route::get('/followup-scheduled/data', [FollowUpController::class, 'getScheduledData'])->name('followup.scheduled.data');
    // Manual call follow-ups (scheduled by hand, on top of the stage schedule).
    Route::get('/followup-manual', [\App\Http\Controllers\Admin\ManualCallFollowupController::class, 'index'])->name('followup.manual.index')->middleware('call-followup-pages');
    Route::get('/followup-manual/leads', [\App\Http\Controllers\Admin\ManualCallFollowupController::class, 'searchLeads'])->name('followup.manual.leads')->middleware('call-followup-pages');
    Route::post('/followup-manual', [\App\Http\Controllers\Admin\ManualCallFollowupController::class, 'store'])->name('followup.manual.store')->middleware('call-followup-pages');
    Route::delete('/followup-manual/{followup}', [\App\Http\Controllers\Admin\ManualCallFollowupController::class, 'destroy'])->name('followup.manual.destroy')->middleware('call-followup-pages');
    Route::get('/followup-setup', [FollowUpController::class, 'setup'])->name('followup.setup')->middleware('call-followup-pages');
    Route::get('/followup-setup/create', [FollowUpController::class, 'setup_create'])->name('followup.setup.create')->middleware('call-followup-pages');
    Route::post('/followup-setup/store', [FollowUpController::class, 'setup_store'])->name('followup.setup.store')->middleware('call-followup-pages');
    Route::get('/leads/{lead}/followup-feed', [FollowUpController::class, 'getLeadFollowupFeed'])->name('leads.followup_feed');
    Route::get('/leads/{lead}/followups-paged', [FollowUpController::class, 'getLeadFollowupsPaged'])->name('leads.followups_paged');
    Route::post('/followups/{followup}/complete', [FollowUpController::class, 'complete'])->name('followup.complete');
    Route::delete('/followups/{followup}', [FollowUpController::class, 'destroy'])->name('followup.destroy');
    Route::patch('/followups/{followup}/reschedule', [FollowUpController::class, 'reschedule'])->name('followup.reschedule');
    Route::patch('/followups/{followup}/type', [FollowUpController::class, 'updateType'])->name('followup.update_type');

    Route::get('/followup-setup/{setup}/edit', [FollowUpController::class, 'setup_edit'])->name('followup.setup.edit')->middleware('call-followup-pages');
    Route::post('/followup-setup/{setup}/update', [FollowUpController::class, 'setup_update'])->name('followup.setup.update')->middleware('call-followup-pages');
    Route::delete('/followup-setup/{setup}/delete', [FollowUpController::class, 'setup_destroy'])->name('followup.setup.destroy')->middleware('call-followup-pages');

    // Tag Management (admin only - enforced in controller)
    Route::get('/tags', [TagController::class, 'index'])->name('tags.index');
    Route::post('/tags', [TagController::class, 'store'])->name('tags.store');
    Route::put('/tags/{tag}', [TagController::class, 'update'])->name('tags.update');
    Route::delete('/tags/{tag}', [TagController::class, 'destroy'])->name('tags.destroy');

    // Pipeline Form Customize
    Route::get('/pipelines/{pipeline}/form-customize', [PipelineController::class, 'formCustomize'])->name('pipelines.form_customize');
    Route::post('/pipelines/{pipeline}/form-customize', [PipelineController::class, 'saveFormCustomize'])->name('pipelines.save_form_customize');

    // Stage Change Rules
    Route::get('/stage-change-rules', [StageChangeRuleController::class, 'index'])->name('stage-change-rules.index');
    Route::get('/stage-change-rules/create', [StageChangeRuleController::class, 'create'])->name('stage-change-rules.create');
    Route::post('/stage-change-rules', [StageChangeRuleController::class, 'store'])->name('stage-change-rules.store');
    Route::post('/stage-change-rules/whatsapp-media', [StageChangeRuleController::class, 'whatsappMediaUpload'])->name('stage-change-rules.whatsapp-media');
    Route::get('/stage-change-rules/{stageChangeRule}/edit', [StageChangeRuleController::class, 'edit'])->name('stage-change-rules.edit');
    Route::put('/stage-change-rules/{stageChangeRule}', [StageChangeRuleController::class, 'update'])->name('stage-change-rules.update');
    Route::delete('/stage-change-rules/{stageChangeRule}', [StageChangeRuleController::class, 'destroy'])->name('stage-change-rules.destroy');
    Route::patch('/stage-change-rules/{stageChangeRule}/toggle-status', [StageChangeRuleController::class, 'toggleStatus'])->name('stage-change-rules.toggle-status');

    // Reply Automation — answers customers who reply to our WhatsApp templates.
    Route::get('/reply-automations', [WhatsappReplyAutomationController::class, 'index'])->name('reply-automations.index');
    Route::get('/reply-automations/create', [WhatsappReplyAutomationController::class, 'create'])->name('reply-automations.create');
    Route::post('/reply-automations', [WhatsappReplyAutomationController::class, 'store'])->name('reply-automations.store');
    Route::get('/reply-automations/logs', [WhatsappReplyAutomationController::class, 'logs'])->name('reply-automations.logs');

    // Shared message library — write an answer once, reuse it across rules.
    Route::get('/reply-automations/messages', [WhatsappReplyAutomationController::class, 'messages'])->name('reply-automations.messages');
    Route::post('/reply-automations/messages', [WhatsappReplyAutomationController::class, 'storeMessage'])->name('reply-automations.messages.store');
    Route::put('/reply-automations/messages/{replyMessage}', [WhatsappReplyAutomationController::class, 'updateMessage'])->name('reply-automations.messages.update');
    Route::delete('/reply-automations/messages/{replyMessage}', [WhatsappReplyAutomationController::class, 'destroyMessage'])->name('reply-automations.messages.destroy');
    Route::patch('/reply-automations/messages/{replyMessage}/default', [WhatsappReplyAutomationController::class, 'setDefaultMessage'])->name('reply-automations.messages.default');
    Route::patch('/reply-automations/messages/{replyMessage}/clear-default', [WhatsappReplyAutomationController::class, 'clearDefaultMessage'])->name('reply-automations.messages.clear-default');
    Route::put('/reply-automations/template-note/{whatsappApiTemplate}', [WhatsappReplyAutomationController::class, 'updateTemplateHint'])->name('reply-automations.template-note');
    Route::post('/reply-automations/whatsapp-media', [WhatsappReplyAutomationController::class, 'whatsappMediaUpload'])->name('reply-automations.whatsapp-media');
    Route::post('/reply-automations/message-media', [WhatsappReplyAutomationController::class, 'messageMediaUpload'])->name('reply-automations.message-media');
    Route::get('/reply-automations/{replyAutomation}/edit', [WhatsappReplyAutomationController::class, 'edit'])->name('reply-automations.edit');
    Route::put('/reply-automations/{replyAutomation}', [WhatsappReplyAutomationController::class, 'update'])->name('reply-automations.update');
    Route::delete('/reply-automations/{replyAutomation}', [WhatsappReplyAutomationController::class, 'destroy'])->name('reply-automations.destroy');
    Route::patch('/reply-automations/{replyAutomation}/toggle-status', [WhatsappReplyAutomationController::class, 'toggleStatus'])->name('reply-automations.toggle-status');

    // Bulk Action (Bulk SMS / WhatsApp / Email — SMS first)
    Route::prefix('bulk-actions')->name('bulk-action.')->group(function () {
        Route::get('/sms', [BulkActionController::class, 'sms'])->name('sms');
        Route::post('/sms/preview', [BulkActionController::class, 'smsPreview'])->name('sms.preview');
        Route::post('/sms', [BulkActionController::class, 'smsStore'])->name('sms.store');
        Route::get('/sms/{batch}/status', [BulkActionController::class, 'smsStatus'])->name('sms.status');
        Route::post('/sms/{batch}/start', [BulkActionController::class, 'smsStart'])->name('sms.start')->middleware('bulkgate.bulk');
        Route::post('/sms/{batch}/recipients/{recipient}/retry', [BulkActionController::class, 'smsRetryRecipient'])->name('sms.recipient.retry')->middleware('bulkgate.bulk');
        Route::post('/sms/{batch}/retry-failed', [BulkActionController::class, 'smsRetryFailed'])->name('sms.retry-failed')->middleware('bulkgate.bulk');
        Route::post('/sms/{batch}/resend', [BulkActionController::class, 'smsResend'])->name('sms.resend')->middleware('bulkgate.bulk');
        Route::delete('/sms/{batch}', [BulkActionController::class, 'smsDestroy'])->name('sms.destroy');

        // Bulk WhatsApp (UI phase — sending/batch actions land in the backend phase)
        Route::get('/whatsapp', [BulkActionController::class, 'whatsapp'])->name('whatsapp');
        Route::post('/whatsapp/preview', [BulkActionController::class, 'whatsappPreview'])->name('whatsapp.preview');
        Route::post('/whatsapp/media', [BulkActionController::class, 'whatsappMediaUpload'])->name('whatsapp.media');
        Route::post('/whatsapp', [BulkActionController::class, 'whatsappStore'])->name('whatsapp.store');
        Route::get('/whatsapp/{batch}/status', [BulkActionController::class, 'whatsappStatus'])->name('whatsapp.status');
        Route::post('/whatsapp/{batch}/start', [BulkActionController::class, 'whatsappStart'])->name('whatsapp.start')->middleware('bulkgate.bulk');
        Route::post('/whatsapp/{batch}/recipients/{recipient}/retry', [BulkActionController::class, 'whatsappRetryRecipient'])->name('whatsapp.recipient.retry')->middleware('bulkgate.bulk');
        Route::post('/whatsapp/{batch}/retry-failed', [BulkActionController::class, 'whatsappRetryFailed'])->name('whatsapp.retry-failed')->middleware('bulkgate.bulk');
        Route::post('/whatsapp/{batch}/resend', [BulkActionController::class, 'whatsappResend'])->name('whatsapp.resend')->middleware('bulkgate.bulk');
        Route::delete('/whatsapp/{batch}', [BulkActionController::class, 'whatsappDestroy'])->name('whatsapp.destroy');

        // Bulk Email (UI phase — sending/batch actions land in the backend phase)
        Route::get('/email', [BulkActionController::class, 'email'])->name('email');
        Route::post('/email/preview', [BulkActionController::class, 'emailPreview'])->name('email.preview');
        Route::post('/email', [BulkActionController::class, 'emailStore'])->name('email.store');
        Route::get('/email/{batch}/status', [BulkActionController::class, 'emailStatus'])->name('email.status');
        Route::post('/email/{batch}/start', [BulkActionController::class, 'emailStart'])->name('email.start')->middleware('bulkgate.bulk');
        Route::post('/email/{batch}/recipients/{recipient}/retry', [BulkActionController::class, 'emailRetryRecipient'])->name('email.recipient.retry')->middleware('bulkgate.bulk');
        Route::post('/email/{batch}/retry-failed', [BulkActionController::class, 'emailRetryFailed'])->name('email.retry-failed')->middleware('bulkgate.bulk');
        Route::post('/email/{batch}/resend', [BulkActionController::class, 'emailResend'])->name('email.resend')->middleware('bulkgate.bulk');
        Route::delete('/email/{batch}', [BulkActionController::class, 'emailDestroy'])->name('email.destroy');
    });

    // WhatsApp API Templates
    Route::get('/whatsapp-api-templates', [WhatsappApiTemplateController::class, 'index'])->name('whatsapp-api-templates.index');
    Route::post('/whatsapp-api-templates', [WhatsappApiTemplateController::class, 'store'])->name('whatsapp-api-templates.store');
    Route::get('/whatsapp-api-templates/fetch', [WhatsappApiTemplateController::class, 'fetchForDropdown'])->name('whatsapp-api-templates.fetch');
    Route::post('/whatsapp-api-templates/sync', [WhatsappApiTemplateController::class, 'syncFromMsg91'])->name('whatsapp-api-templates.sync');
    Route::delete('/whatsapp-api-templates/{whatsappApiTemplate}', [WhatsappApiTemplateController::class, 'destroy'])->name('whatsapp-api-templates.destroy');

    // Formula Rules
    Route::get('/formula-rules', [FormulaController::class, 'index'])->name('formula-rules.index');
    Route::get('/formula-rules/create', [FormulaController::class, 'create'])->name('formula-rules.create');
    Route::post('/formula-rules', [FormulaController::class, 'store'])->name('formula-rules.store');
    Route::get('/formula-rules/{formulaRule}/edit', [FormulaController::class, 'edit'])->name('formula-rules.edit');
    Route::put('/formula-rules/{formulaRule}', [FormulaController::class, 'update'])->name('formula-rules.update');
    Route::delete('/formula-rules/{formulaRule}', [FormulaController::class, 'destroy'])->name('formula-rules.destroy');
    Route::patch('/formula-rules/{formulaRule}/toggle-status', [FormulaController::class, 'toggleStatus'])->name('formula-rules.toggle-status');
    Route::get('/formula-rules/email-templates/sync', [FormulaController::class, 'syncEmailTemplates'])->name('formula-rules.email-templates.sync');
    Route::get('/pipelines/{pipeline}/stages', [FormulaController::class, 'stagesByPipeline'])->name('pipelines.stages');

    // Whatsapp Followup
    Route::get('/whatsapp-followup-setup', [FollowUpController::class, 'whatsapp_setup'])->name('whatsapp.followup.setup');
    Route::get('/whatsapp-followup-setup/create', [FollowUpController::class, 'whatsapp_setup_create'])->name('whatsapp.followup.setup.create');
    Route::post('/whatsapp-followup-setup/store', [FollowUpController::class, 'whatsapp_setup_store'])->name('whatsapp.followup.setup.store');
    Route::get('/whatsapp-followup-setup/{setup}/edit', [FollowUpController::class, 'whatsapp_setup_edit'])->name('whatsapp.followup.setup.edit');
    Route::post('/whatsapp-followup-setup/{setup}/update', [FollowUpController::class, 'whatsapp_setup_update'])->name('whatsapp.followup.setup.update');
    Route::delete('/whatsapp-followup-setup/{setup}/delete', [FollowUpController::class, 'whatsapp_setup_destroy'])->name('whatsapp.followup.setup.destroy');

    // Call Outcome Types
    Route::resource('call-outcome-types', CallOutcomeTypeController::class)->names('call-outcome-types');

    // Connect Website (CRUD)
    Route::resource('connect-websites', ConnectWebsiteController::class)
        ->names('connect-websites')
        ->except(['show']);

    // WhatsApp Accounts (CRUD)
    Route::resource('whatsapp-accounts', WhatsAppAccountController::class)
        ->names('whatsapp-accounts')
        ->except(['show']);

    // Website Integrations: inbound ecommerce events move leads between stages.
    Route::controller(\App\Http\Controllers\Admin\WebsiteIntegrationController::class)
        ->prefix('website-integrations')
        ->name('website-integrations.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->name('show');
            Route::get('/{id}/edit', 'edit')->name('edit');
            Route::put('/{id}', 'update')->name('update');
            Route::delete('/{id}', 'destroy')->name('destroy');
            Route::post('/{id}/mapping', 'saveMapping')->name('mapping.save');
            Route::post('/{id}/logs/clear', 'clearLogs')->name('logs.clear');
        });

    // Outgoing webhooks: send CRM events (new lead, WhatsApp message, ...) to
    // each company's own URLs.
    Route::controller(\App\Http\Controllers\Admin\WebhookController::class)
        ->prefix('webhooks')
        ->name('webhooks.')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::get('/{id}/edit', 'edit')->whereNumber('id')->name('edit');
            Route::put('/{id}', 'update')->whereNumber('id')->name('update');
            Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
            Route::post('/{id}/test', 'test')->whereNumber('id')->middleware('throttle:10,1')->name('test');
            Route::post('/{id}/rotate-secret', 'rotateSecret')->whereNumber('id')->name('rotate-secret');
            Route::post('/{id}/deliveries/{deliveryId}/resend', 'resend')
                ->whereNumber(['id', 'deliveryId'])->middleware('throttle:30,1')->name('resend');
        });

    // Team Notes
    Route::get('/team-notes', [TeamNoteController::class, 'index'])->name('team-notes.index');
    Route::post('/team-notes', [TeamNoteController::class, 'store'])->name('team-notes.store');
    Route::post('/team-notes/{teamNote}', [TeamNoteController::class, 'update'])->name('team-notes.update');
    Route::delete('/team-notes/{teamNote}', [TeamNoteController::class, 'destroy'])->name('team-notes.destroy');

    // Location (Countries, States, Cities from JSON)
    Route::get('/location/countries', [LocationController::class, 'countries'])->name('location.countries');
    Route::get('/location/states', [LocationController::class, 'states'])->name('location.states');
    Route::get('/location/cities', [LocationController::class, 'cities'])->name('location.cities');
});
