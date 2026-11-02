    <style>
    /* Marks a pipeline sitting in vacation mode. Defined here rather than on
       the pipeline page because the sidebar renders on every screen, and the
       whole point of the marker is to be visible from wherever you are. */
    .menu-item .vacation-dot {
        color: #f59e0b;
        font-size: 10px;
        margin-left: 4px;
        vertical-align: middle;
    }

    /* ============ Pipeline Responsibles multi-select ============ */
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple {
        min-height: 36px;
        border: 1px solid var(--bs-border-color);
        border-radius: 8px;
        background: var(--bs-body-bg);
        padding: 2px 4px;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .pipeline-responsibles-wrap .select2-container--default.select2-container--focus .select2-selection--multiple,
    .pipeline-responsibles-wrap .select2-container--default.select2-container--open .select2-selection--multiple {
        border-color: var(--bs-primary);
        box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), 0.15);
    }
    .pipeline-responsibles-wrap .select2-container .select2-selection--multiple .select2-selection__rendered {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
        padding: 2px 4px;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice {
        position: relative;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: linear-gradient(135deg, rgba(var(--bs-primary-rgb),0.12), rgba(140,110,255,0.12));
        border: 1px solid rgba(var(--bs-primary-rgb), 0.25);
        color: var(--bs-body-color);
        border-radius: 999px;
        padding: 2px 22px 2px 4px;
        margin: 0;
        font-size: 0.72rem;
        line-height: 1.3;
        max-width: 100%;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__display {
        padding-left: 0 !important;
        padding-right: 0 !important;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
        position: absolute !important;
        left: auto !important;
        right: 3px !important;
        top: 50% !important;
        transform: translateY(-50%);
        width: 16px;
        height: 16px;
        border: none !important;
        border-radius: 50%;
        background: transparent !important;
        color: var(--bs-secondary-color);
        font-size: 12px;
        line-height: 1;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0 !important;
        margin: 0 !important;
        cursor: pointer;
        transition: background-color .15s ease, color .15s ease;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__remove > span {
        display: inline-block;
        line-height: 1;
        margin-top: -2px;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection--multiple .select2-selection__choice__remove:hover {
        color: #fff !important;
        background-color: var(--bs-danger) !important;
    }
    .pipeline-responsibles-wrap .pr-avatar {
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--bs-primary), #8c6eff);
        color: #fff;
        font-size: 0.62rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        text-transform: uppercase;
        letter-spacing: 0;
    }
    .pipeline-responsibles-wrap .pr-name {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        max-width: 140px;
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-search--inline .select2-search__field {
        font-size: 0.75rem;
        margin-top: 4px;
        color: var(--bs-body-color);
    }
    .pipeline-responsibles-wrap .select2-container--default .select2-selection__placeholder {
        color: var(--bs-secondary-color);
        font-size: 0.78rem;
    }

    /* Dropdown panel */
    .select2-container--pipeline-responsibles .select2-dropdown {
        border: 1px solid var(--bs-border-color);
        border-radius: 10px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
        overflow: hidden;
        background: var(--bs-body-bg);
    }
    .select2-container--pipeline-responsibles .select2-search--dropdown {
        padding: 8px;
        border-bottom: 1px solid var(--bs-border-color);
    }
    .select2-container--pipeline-responsibles .select2-search--dropdown .select2-search__field {
        border: 1px solid var(--bs-border-color);
        border-radius: 8px;
        padding: 6px 10px;
        font-size: 0.8rem;
        outline: none;
        background: var(--bs-secondary-bg);
        color: var(--bs-body-color);
    }
    .select2-container--pipeline-responsibles .select2-search--dropdown .select2-search__field:focus {
        border-color: var(--bs-primary);
        box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), 0.15);
    }
    .select2-container--pipeline-responsibles .select2-results__options {
        max-height: 220px;
    }
    .select2-container--pipeline-responsibles .select2-results__option {
        padding: 8px 10px;
        font-size: 0.8rem;
        color: var(--bs-body-color);
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .select2-container--pipeline-responsibles .select2-results__option--highlighted[aria-selected] {
        background-color: rgba(var(--bs-primary-rgb), 0.1);
        color: var(--bs-body-color);
    }
    .select2-container--pipeline-responsibles .select2-results__option[aria-selected=true] {
        background-color: rgba(var(--bs-primary-rgb), 0.18);
        color: var(--bs-body-color);
        font-weight: 600;
    }
    .select2-container--pipeline-responsibles .pr-result {
        display: flex;
        align-items: center;
        gap: 10px;
        width: 100%;
        min-width: 0;
    }
    .select2-container--pipeline-responsibles .pr-result .pr-avatar {
        width: 28px;
        height: 28px;
        font-size: 0.72rem;
    }
    .select2-container--pipeline-responsibles .pr-result .pr-meta {
        display: flex;
        flex-direction: column;
        min-width: 0;
        line-height: 1.2;
    }
    .select2-container--pipeline-responsibles .pr-result .pr-meta .pr-name {
        font-weight: 600;
        font-size: 0.8rem;
        color: var(--bs-body-color);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .select2-container--pipeline-responsibles .pr-result .pr-meta .pr-email {
        font-size: 0.68rem;
        color: var(--bs-secondary-color);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
</style>
<!-- begin::SetuCRM Sidebar Menu -->
    <aside class="app-menubar-tabs" id="appMenubar">
        <div class="app-navbar-brand">
            <a class="navbar-brand-logo" href="{{ route('admin.dashboard') }}">
                <img src="{{ asset('assets/images/logo.svg') }}" alt="SetuCRM Admin Dashboard Logo">
            </a>
        </div>
        <div class="app-navbar-tabs" data-simplebar>
            <ul class="nav" id="appMenubarTabs" role="tablist" aria-orientation="vertical">
                <li class="nav-item" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Dashboard">
                    <a class="menu-link {{ request()->routeIs('admin.dashboard') || request()->routeIs('admin.team-notes.*') ? 'active' : '' }}" href="#dashboardTab" role="tab" aria-controls="dashboardTab"
                        aria-selected="{{ request()->routeIs('admin.dashboard') || request()->routeIs('admin.team-notes.*') ? 'true' : 'false' }}" data-bs-toggle="tab">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none"
                            xmlns="http://www.w3.org/2000/svg">
                            <path opacity="0.5"
                                d="M2 12.2039C2 9.91549 2 8.77128 2.5192 7.82274C3.0384 6.87421 3.98695 6.28551 5.88403 5.10813L7.88403 3.86687C9.88939 2.62229 10.8921 2 12 2C13.1079 2 14.1106 2.62229 16.116 3.86687L18.116 5.10812C20.0131 6.28551 20.9616 6.87421 21.4808 7.82274C22 8.77128 22 9.91549 22 12.2039V13.725C22 17.6258 22 19.5763 20.8284 20.7881C19.6569 22 17.7712 22 14 22H10C6.22876 22 4.34315 22 3.17157 20.7881C2 19.5763 2 17.6258 2 13.725V12.2039Z"
                                stroke="var(--bs-heading-color)" stroke-width="2" />
                            <path d="M12 15V18" stroke="var(--bs-heading-color)" stroke-width="2"
                                stroke-linecap="round" />
                        </svg>
                    </a>
                </li>
                @canany(['category.view', 'product.view', 'contact.view'])
                    <li class="nav-item" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="List">
                        <a class="menu-link {{ request()->routeIs('admin.category.*') || request()->routeIs('admin.product.*') || request()->routeIs('admin.contact.*') ? 'active' : '' }}" href="#appsTab" role="tab" aria-controls="appsTab" aria-selected="{{ request()->routeIs('admin.category.*') || request()->routeIs('admin.product.*') || request()->routeIs('admin.contact.*') ? 'true' : 'false' }}"
                            data-bs-toggle="tab">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path opacity="0.5"
                                    d="M16 4.00195C18.175 4.01406 19.3529 4.11051 20.1213 4.87889C21 5.75757 21 7.17179 21 10.0002V16.0002C21 18.8286 21 20.2429 20.1213 21.1215C19.2426 22.0002 17.8284 22.0002 15 22.0002H9C6.17157 22.0002 4.75736 22.0002 3.87868 21.1215C3 20.2429 3 18.8286 3 16.0002V10.0002C3 7.17179 3 5.75757 3.87868 4.87889C4.64706 4.11051 5.82497 4.01406 8 4.00195"
                                    stroke="var(--bs-heading-color)" stroke-width="2" />
                                <path d="M7 14.5H15" stroke="var(--bs-heading-color)" stroke-width="2"
                                    stroke-linecap="round" />
                                <path opacity="0.5" d="M7 18H12.5" stroke="var(--bs-heading-color)" stroke-width="2"
                                    stroke-linecap="round" />
                                <path
                                    d="M8 3.5C8 2.67157 8.67157 2 9.5 2H14.5C15.3284 2 16 2.67157 16 3.5V4.5C16 5.32843 15.3284 6 14.5 6H9.5C8.67157 6 8 5.32843 8 4.5V3.5Z"
                                    stroke="var(--bs-heading-color)" stroke-width="2" />
                            </svg>
                        </a>
                    </li>
                @endcanany
                @can('datasource.view')
                <li class="nav-item" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Data Source">
                    <a class="menu-link {{ request()->routeIs('admin.datasource.index') ? 'active' : '' }}" href="#dataSourceTab" role="tab" aria-controls="dataSourceTab" aria-selected="{{ request()->routeIs('admin.datasource.index') ? 'true' : 'false' }}"
                        data-bs-toggle="tab">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M21 8C21 11.3137 16.9706 14 12 14C7.02944 14 3 11.3137 3 8C3 4.68629 7.02944 2 12 2C16.9706 2 21 4.68629 21 8Z" stroke="var(--bs-heading-color)" stroke-width="2"/>
                            <path opacity="0.5" d="M3 8V16C3 19.3137 7.02944 22 12 22C16.9706 22 21 19.3137 21 16V8" stroke="var(--bs-heading-color)" stroke-width="2"/>
                            <path opacity="0.5" d="M3 12C3 15.3137 7.02944 18 12 18C16.9706 18 21 15.3137 21 12" stroke="var(--bs-heading-color)" stroke-width="2"/>
                        </svg>
                    </a>
                </li>
                @endcan
                @can('pipeline.view')
                <li class="nav-item" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Pipeline">
                    <a class="menu-link {{ request()->routeIs('admin.pipelines.*') ? 'active' : '' }}" href="#pagesTab" role="tab" aria-controls="pagesTab" aria-selected="{{ request()->routeIs('admin.pipelines.*') ? 'true' : 'false' }}"
                        data-bs-toggle="tab">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none"
                            xmlns="http://www.w3.org/2000/svg">
                            <path opacity="0.5" d="M3 22H21" stroke="var(--bs-heading-color)" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" />
                            <path
                                d="M3 11C3 10.0572 3 9.58579 3.29289 9.29289C3.58579 9 4.05719 9 5 9C5.94281 9 6.41421 9 6.70711 9.29289C7 9.58579 7 10.0572 7 11V17C7 17.9428 7 18.4142 6.70711 18.7071C6.41421 19 5.94281 19 5 19C4.05719 19 3.58579 19 3.29289 18.7071C3 18.4142 3 17.9428 3 17V11Z"
                                stroke="var(--bs-heading-color)" stroke-width="2" />
                            <path
                                d="M10 7C10 6.05719 10 5.58579 10.2929 5.29289C10.5858 5 11.0572 5 12 5C12.9428 5 13.4142 5 13.7071 5.29289C14 5.58579 14 6.05719 14 7V17C14 17.9428 14 18.4142 13.7071 18.7071C13.4142 19 12.9428 19 12 19C11.0572 19 10.5858 19 10.2929 18.7071C10 18.4142 10 17.9428 10 17V7Z"
                                stroke="var(--bs-heading-color)" stroke-width="2" />
                            <path
                                d="M17 4C17 3.05719 17 2.58579 17.2929 2.29289C17.5858 2 18.0572 2 19 2C19.9428 2 20.4142 2 20.7071 2.29289C21 2.58579 21 3.05719 21 4V17C21 17.9428 21 18.4142 20.7071 18.7071C20.4142 19 19.9428 19 19 19C18.0572 19 17.5858 19 17.2929 18.7071C17 18.4142 17 17.9428 17 17V4Z"
                                stroke="var(--bs-heading-color)" stroke-width="2" />
                        </svg>

                    </a>
                </li>
                @endcan
                @include('social.partials.chats-rail')

                @can('pipeline.automation.view')
                <li class="nav-item" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Pipeline Automation">
                    <a class="menu-link {{ request()->routeIs('admin.automation-overview.*') ? 'active' : '' }}"
                        href="#automationTab" role="tab" aria-controls="automationTab"
                        aria-selected="{{ request()->routeIs('admin.automation-overview.*') ? 'true' : 'false' }}"
                        data-bs-toggle="tab">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none"
                            xmlns="http://www.w3.org/2000/svg">
                            <path d="M13 2L3 14H12L11 22L21 10H12L13 2Z" stroke="var(--bs-heading-color)" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </a>
                </li>
                @endcan

                <li class="nav-item" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Follow Up">
                    <a class="menu-link {{ request()->routeIs('admin.followup.*') ? 'active' : '' }}" href="#followupTab" role="tab" aria-controls="followupTab" aria-selected="{{ request()->routeIs('admin.followup.*') ? 'true' : 'false' }}"
                        data-bs-toggle="tab">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none"
                            xmlns="http://www.w3.org/2000/svg">
                            <path opacity="0.5"
                                d="M3 12C3 16.9706 7.02944 21 12 21C16.9706 21 21 16.9706 21 12C21 7.02944 16.9706 3 12 3C9.07433 3 6.46339 4.39414 4.8 6.5"
                                stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round" />
                            <path d="M3 2V7H8" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round" />
                            <path d="M12 7V12L15 15" stroke="var(--bs-heading-color)" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </a>
                </li>

                @canany(['bulk_sms.view', 'bulk_whatsapp.view', 'bulk_email.view', 'sms.view'])
                <li class="nav-item" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Bulk Action">
                    <a class="menu-link {{ request()->routeIs('admin.bulk-action.*') || request()->routeIs('admin.sms-template.*') || request()->routeIs('admin.sms-provider.*') ? 'active' : '' }}" href="#bulkActionTab" role="tab" aria-controls="bulkActionTab" aria-selected="{{ request()->routeIs('admin.bulk-action.*') || request()->routeIs('admin.sms-template.*') || request()->routeIs('admin.sms-provider.*') ? 'true' : 'false' }}"
                        data-bs-toggle="tab">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none"
                            xmlns="http://www.w3.org/2000/svg">
                            <path d="M12 2L2 7L12 12L22 7L12 2Z" stroke="var(--bs-heading-color)" stroke-width="2"
                                stroke-linejoin="round" />
                            <path opacity="0.5" d="M2 12L12 17L22 12" stroke="var(--bs-heading-color)" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" />
                            <path opacity="0.5" d="M2 17L12 22L22 17" stroke="var(--bs-heading-color)" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </a>
                </li>
                @endcanany




                @can('profile.view')
                    <li class="nav-item-hr"></li>
                    <li class="nav-item" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Profile">
                        <a class="menu-link" href="#profileTab" role="tab" aria-controls="profileTab" aria-selected="false"
                            data-bs-toggle="tab">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path opacity="0.5"
                                    d="M12 11C14.2091 11 16 9.20914 16 7C16 4.79086 14.2091 3 12 3C9.79086 3 8 4.79086 8 7C8 9.20914 9.79086 11 12 11Z"
                                    stroke="var(--bs-heading-color)" stroke-width="2" />
                                <path
                                    d="M6 21V19C6 16.7909 7.79086 15 10 15H14C16.2091 15 18 16.7909 18 19V21"
                                    stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round" />
                            </svg>
                        </a>
                    </li>
                @endcan

                @canany(['role.view', 'user.view', 'email_marketing.view', 'formula.rule.view'])
                    <li class="nav-item" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="User">
                        <a class="menu-link {{ request()->routeIs('admin.roles.*') || request()->routeIs('admin.users.*') || request()->routeIs('admin.tags.*') || request()->routeIs('admin.call-outcome-types.*') || request()->routeIs('admin.followup.setup*') || request()->routeIs('admin.followup.type*') || request()->routeIs('admin.whatsapp.followup.*') || request()->routeIs('admin.connect-websites.*') || request()->routeIs('admin.whatsapp-accounts.*') || request()->routeIs('admin.formula-rules.*') || request()->routeIs('admin.stage-change-rules.*') || request()->routeIs('admin.reply-automations.*') || request()->routeIs('leadmail.*') ? 'active' : '' }}" href="#settingsTab" role="tab" aria-controls="settingsTab"
                            aria-selected="{{ request()->routeIs('admin.roles.*') || request()->routeIs('admin.users.*') || request()->routeIs('admin.tags.*') || request()->routeIs('admin.call-outcome-types.*') || request()->routeIs('admin.followup.setup*') || request()->routeIs('admin.followup.type*') || request()->routeIs('admin.whatsapp.followup.*') || request()->routeIs('admin.connect-websites.*') || request()->routeIs('admin.whatsapp-accounts.*') || request()->routeIs('admin.formula-rules.*') || request()->routeIs('admin.stage-change-rules.*') || request()->routeIs('admin.reply-automations.*') || request()->routeIs('leadmail.*') ? 'true' : 'false' }}" data-bs-toggle="tab">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none"
                                xmlns="http://www.w3.org/2000/svg">
                                <path
                                    d="M12 15.5C13.933 15.5 15.5 13.933 15.5 12C15.5 10.067 13.933 8.5 12 8.5C10.067 8.5 8.5 10.067 8.5 12C8.5 13.933 10.067 15.5 12 15.5Z"
                                    stroke="var(--bs-heading-color)" stroke-width="2" />

                                <path opacity="0.5"
                                    d="M19.4 15A1.65 1.65 0 0 0 19.73 16.82L19.8 16.89A2 2 0 1 1 16.97 19.72L16.9 19.65A1.65 1.65 0 0 0 15.08 19.32A1.65 1.65 0 0 0 14 21V21.2A2 2 0 1 1 10 21.2V21A1.65 1.65 0 0 0 8.92 19.32A1.65 1.65 0 0 0 7.1 19.65L7.03 19.72A2 2 0 1 1 4.2 16.89L4.27 16.82A1.65 1.65 0 0 0 4.6 15A1.65 1.65 0 0 0 3 14H2.8A2 2 0 1 1 2.8 10H3A1.65 1.65 0 0 0 4.6 9A1.65 1.65 0 0 0 4.27 7.18L4.2 7.11A2 2 0 1 1 7.03 4.28L7.1 4.35A1.65 1.65 0 0 0 8.92 4.68H9A1.65 1.65 0 0 0 10 3V2.8A2 2 0 1 1 14 2.8V3A1.65 1.65 0 0 0 15.08 4.68A1.65 1.65 0 0 0 16.9 4.35L16.97 4.28A2 2 0 1 1 19.8 7.11L19.73 7.18A1.65 1.65 0 0 0 19.4 9V9.08A1.65 1.65 0 0 0 21 10H21.2A2 2 0 1 1 21.2 14H21A1.65 1.65 0 0 0 19.4 15Z"
                                    stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round" />
                            </svg>
                        </a>
                    </li>
                @endcanany

                <li class="nav-item mt-5" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Logout">
                    <a class="menu-link" href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form-sidebar').submit();">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none"
                            xmlns="http://www.w3.org/2000/svg">
                            <path opacity="0.5"
                                d="M9.00195 7C9.01406 4.82497 9.11051 3.64706 9.87889 2.87868C10.7576 2 12.1718 2 15.0002 2H16.0002C18.8286 2 20.2429 2 21.1215 2.87868C22.0002 3.75736 22.0002 5.17157 22.0002 8V16C22.0002 18.8284 22.0002 20.2426 21.1215 21.1213C20.2429 22 18.8286 22 16.0002 22H15.0002C12.1718 22 10.7576 22 9.87889 21.1213C9.11051 20.3529 9.01406 19.175 9.00195 17"
                                stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round" />
                            <path d="M15 12H2M2 12L5.5 9M2 12L5.5 15" stroke="var(--bs-heading-color)"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </a>
                    <form id="logout-form-sidebar" action="{{ route('logout') }}" method="POST" class="d-none">
                        @csrf
                    </form>
                </li>

            </ul>
        </div>
        <div class="app-tab-content">
            <div class="app-side-brands">
                <a class="navbar-brand-text" href="{{ route('admin.dashboard') }}">Setu CRM</a>
            </div>
            <div class="app-content-inner">
                <div class="tab-content" id="appMenubarTabsContent">
                    <div class="tab-pane fade {{ request()->routeIs('admin.dashboard') || request()->routeIs('admin.team-notes.*') ? 'show active' : '' }}" id="dashboardTab" role="tabpanel" tabindex="0">
                        <nav class="app-navbar" data-simplebar>
                            <ul class="side-menubar">
                                <li class="menu-heading">
                                    <span class="menu-label">Dashboard</span>
                                </li>
                                <li class="menu-item">
                                    <a class="menu-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}" role="button">
                                        <i class="fi fi-rr-house-blank"></i>
                                        <span class="menu-label">Dashboard</span>
                                    </a>
                                </li>
                                @can('team_notes.view')
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.team-notes.*') ? 'active' : '' }}" href="{{ route('admin.team-notes.index') }}" role="button">
                                            <i class="fi fi-rr-document"></i>
                                            <span class="menu-label">Team Notes</span>
                                        </a>
                                    </li>
                                @endcan
                            </ul>
                        </nav>
                    </div>
                    <div class="tab-pane fade {{ request()->routeIs('admin.category.*') || request()->routeIs('admin.product.*') || request()->routeIs('admin.contact.*') ? 'show active' : '' }}" id="appsTab" role="tabpanel" tabindex="0">
                        <nav class="app-navbar" data-simplebar>
                            <ul class="side-menubar">
                                @canany(['category.view', 'product.view'])
                                    <li class="menu-heading">
                                        <span class="menu-label">Product List</span>
                                    </li>
                                @endcanany
                                @can('category.view')
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.category.*') ? 'active' : '' }}" href="{{ route('admin.category.index') }}">
                                            <i class="fi fi-rr-apps"></i>
                                            <span class="menu-label">Category</span>
                                        </a>
                                    </li>
                                @endcan
                                @can('product.view')
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.product.*') ? 'active' : '' }}" href="{{ route('admin.product.index') }}">
                                            <i class="fi fi-rr-box"></i>
                                            <span class="menu-label">Products</span>
                                        </a>
                                    </li>
                                @endcan
                                @if (
                                    (auth()->user()->can('category.view') || auth()->user()->can('product.view')) &&
                                        auth()->user()->can('contact.view'))
                                    <li>
                                        <div class="menu-divider"></div>
                                    </li>
                                @endif
                                @can('contact.view')
                                    <li class="menu-heading">
                                        <span class="menu-label">List</span>
                                    </li>
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.contact.*') ? 'active' : '' }}" href="{{ route('admin.contact.index') }}">
                                            <i class="fi fi-rr-address-book"></i>
                                            <span class="menu-label">Contacts</span>
                                        </a>
                                    </li>
                                @endcan

                                @if (auth()->user()->can('contact.view') &&
                                        (auth()->user()->can('contact.source.view') ||
                                            auth()->user()->can('contact.type.view') ||
                                            auth()->user()->can('contact.transport.view') ||
                                            auth()->user()->can('contact.branding.view') ||
                                            auth()->user()->can('lead.call_outcome.view')))
                                    <li>
                                        <div class="menu-divider"></div>
                                    </li>
                                @endif

                                @canany(['contact.source.view', 'contact.type.view', 'contact.transport.view', 'contact.branding.view', 'lead.call_outcome.view'])
                                    <li class="menu-heading">
                                        <span class="menu-label">Other</span>
                                    </li>
                                    @can('contact.source.view')
                                        <li class="menu-item">
                                            <a class="menu-link {{ request()->routeIs('admin.sources.*') ? 'active' : '' }}"
                                                href="{{ route('admin.sources.index') }}">
                                                <i class="fi fi-rr-database"></i>
                                                <span class="menu-label">Source</span>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('contact.type.view')
                                        <li class="menu-item">
                                            <a class="menu-link {{ request()->routeIs('admin.contact-types.*') ? 'active' : '' }}"
                                                href="{{ route('admin.contact-types.index') }}">
                                                <i class="fi fi-rr-list"></i>
                                                <span class="menu-label">Contact Type</span>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('contact.transport.view')
                                        <li class="menu-item">
                                            <a class="menu-link {{ request()->routeIs('admin.transports.*') ? 'active' : '' }}"
                                                href="{{ route('admin.transports.index') }}">
                                                <i class="fi fi-rr-truck-side"></i>
                                                <span class="menu-label">Transport</span>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('contact.branding.view')
                                        <li class="menu-item">
                                            <a class="menu-link {{ request()->routeIs('admin.brandings.*') ? 'active' : '' }}"
                                                href="{{ route('admin.brandings.index') }}">
                                                <i class="fi fi-rr-megaphone"></i>
                                                <span class="menu-label">Branding</span>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('lead.call_outcome.view')
                                        <li class="menu-item">
                                            <a class="menu-link {{ request()->routeIs('admin.call-outcome-types.*') ? 'active' : '' }}"
                                                href="{{ route('admin.call-outcome-types.index') }}">
                                                <i class="fi fi-rr-phone-call"></i>
                                                <span class="menu-label">Call Outcome</span>
                                            </a>
                                        </li>
                                    @endcan
                                @endcanany
                            </ul>
                        </nav>
                    </div>

                    @can('datasource.view')
                    <div class="tab-pane fade {{ request()->routeIs('admin.datasource.index') ? 'show active' : '' }}" id="dataSourceTab" role="tabpanel" tabindex="0">
                        <nav class="app-navbar" data-simplebar>
                            <ul class="side-menubar">
                                <li class="menu-heading">
                                    <span class="menu-label">Data Source</span>
                                </li>
                                @isset($dsPipelines)
                                    @foreach ($dsPipelines as $dsp)
                                        <li class="menu-item">
                                            @php
                                                $isDsActive = false;
                                                if(request()->routeIs('admin.datasource.index')) {
                                                    $activeDsId = request('ds_pipeline_id') ?? ($dsPipelines->first()->id ?? null);
                                                    if($activeDsId == $dsp->id) {
                                                        $isDsActive = true;
                                                    }
                                                }
                                            @endphp
                                            <a class="menu-link {{ $isDsActive ? 'active' : '' }}"
                                                href="{{ route('admin.datasource.index', ['ds_pipeline_id' => $dsp->id]) }}">
                                                <i class="fi fi-rr-database"></i>
                                                <span class="menu-label">{{ $dsp->name }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                @endisset
                            </ul>
                        </nav>
                    </div>
                    @endcan

                    @can('pipeline.view')
                    <div class="tab-pane fade {{ request()->routeIs('admin.pipelines.*') ? 'show active' : '' }}" id="pagesTab" role="tabpanel" tabindex="0">
                        <nav class="app-navbar" data-simplebar>
                            <ul class="side-menubar">
                                @can('pipeline.create')
                                    <li class="menu-heading d-flex align-items-center justify-content-between">
                                        <span class="menu-label">Pipeline</span>
                                        <a href="javascript:void(0);" id="addPipelineBtn" class="text-primary">
                                            <i class="fi fi-rr-plus"></i>
                                        </a>
                                    </li>
                                    <li class="menu-item d-none" id="addPipelineForm">
                                        <div class="px-3 pb-2">
                                            <div class="mb-2 pipeline-responsibles-wrap">
                                                <label class="form-label text-2xs text-muted mb-1 d-flex align-items-center gap-1" for="pipelineResponsibles">
                                                    <i class="fi fi-rr-user text-primary"></i>
                                                    <span>Responsible</span>
                                                </label>
                                                <select id="pipelineResponsibles" class="pipeline-responsibles-select" data-placeholder="Search & select user...">
                                                    <option value=""></option>
                                                    @isset($sidebarAssignableUsers)
                                                        @foreach ($sidebarAssignableUsers as $u)
                                                            <option value="{{ $u->id }}"
                                                                data-name="{{ $u->name }}"
                                                                data-email="{{ $u->email }}">{{ $u->name }}</option>
                                                        @endforeach
                                                    @endisset
                                                </select>
                                                <div id="pipelineResponsiblesError" class="invalid-feedback d-block"></div>
                                            </div>

                                            <input type="text"
                                                class="form-control border-0 border-bottom rounded-0 p-0 mb-2"
                                                id="pipelineName" placeholder="Pipeline Name"
                                                style="border-bottom: 2px solid var(--bs-primary) !important; background: transparent;">
                                            <div id="pipelineNameError" class="invalid-feedback d-block mb-2"></div>

                                            @if (empty($sidebarMasterPipelineExists))
                                                <div class="form-check form-switch custom-switch-primary mb-2">
                                                    <input class="form-check-input" type="checkbox" id="pipelineIsMaster">
                                                    <label class="form-check-label text-2xs" for="pipelineIsMaster">
                                                        Make this the Master Pipeline
                                                    </label>
                                                </div>
                                                <div id="pipelineIsMasterError" class="invalid-feedback d-block mb-2"></div>
                                            @endif

                                            <div class="d-flex align-items-center justify-content-end gap-2">
                                                <a href="javascript:void(0);" class="text-success fs-5"
                                                    id="createPipelineBtn">
                                                    <i class="fi fi-rr-check"></i>
                                                </a>
                                                <a href="javascript:void(0);" class="text-danger fs-5"
                                                    id="cancelPipelineBtn">
                                                    <i class="fi fi-rr-cross-small"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </li>
                                @else
                                    <li class="menu-heading">
                                        <span class="menu-label">Pipeline</span>
                                    </li>
                                @endcan
                                @isset($pipelines)
                                    @php
                                        $masterPipelines = $pipelines->where('is_master', true);
                                        $nonMasterPipelines = $pipelines->where('is_master', false);
                                        // A pipeline counts as a "Sub Pipeline" once any of its stages
                                        // was defined on its own (master_stage_id null) rather than
                                        // copied from the master pipeline's stage set.
                                        $subPipelines = $nonMasterPipelines->filter(function ($p) {
                                            return $p->stages->contains(function ($s) {
                                                return is_null($s->master_stage_id);
                                            });
                                        });
                                        $subPipelineIds = $subPipelines->pluck('id');
                                        $employeePipelines = $nonMasterPipelines->reject(function ($p) use ($subPipelineIds) {
                                            return $subPipelineIds->contains($p->id);
                                        });
                                    @endphp
                                    @foreach ($masterPipelines as $p)
                                        <li class="menu-item">
                                            @php
                                                $isActive = false;
                                                if(request()->routeIs('admin.pipelines.index')) {
                                                    $activePipelineId = request('pipeline_id') ?? ($pipelines->first()->id ?? null);
                                                    if($activePipelineId == $p->id) {
                                                        $isActive = true;
                                                    }
                                                }
                                            @endphp
                                            <a class="menu-link {{ $isActive ? 'active' : '' }}"
                                                href="{{ route('admin.pipelines.index', ['pipeline_id' => $p->id]) }}">
                                                <i class="fi fi-rr-list"></i>
                                                <span class="menu-label">{{ $p->name }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                    @if(!empty($sidebarMasterPipelineExists))
                                        @if($employeePipelines->isNotEmpty())
                                            <li class="menu-heading mt-1">
                                                <span class="menu-label">Employee Pipeline</span>
                                            </li>
                                            @foreach($employeePipelines as $ep)
                                                <li class="menu-item">
                                                    @php
                                                        $isEpActive = false;
                                                        if(request()->routeIs('admin.pipelines.index')) {
                                                            $activePipelineId = request('pipeline_id') ?? ($pipelines->first()->id ?? null);
                                                            if($activePipelineId == $ep->id) {
                                                                $isEpActive = true;
                                                            }
                                                        }
                                                    @endphp
                                                    <a class="menu-link {{ $isEpActive ? 'active' : '' }}"
                                                        href="{{ route('admin.pipelines.index', ['pipeline_id' => $ep->id]) }}">
                                                        <i class="fi fi-rr-list"></i>
                                                        <span class="menu-label">{{ $ep->name }}</span>
                                                        @if ($ep->is_paused)
                                                            <i class="fi fi-rr-umbrella-beach vacation-dot"
                                                                title="Vacation mode — follow-ups frozen"></i>
                                                        @endif
                                                    </a>
                                                </li>
                                            @endforeach
                                        @endif
                                        <li class="menu-heading mt-1 d-flex align-items-center justify-content-between">
                                            <span class="menu-label">Sub Pipeline</span>
                                            @can('pipeline.create')
                                                <a href="javascript:void(0);" id="addSubPipelineSidebarBtn" class="text-primary">
                                                    <i class="fi fi-rr-plus"></i>
                                                </a>
                                            @endcan
                                        </li>
                                        @foreach($subPipelines as $sp)
                                            <li class="menu-item">
                                                @php
                                                    $isSpActive = false;
                                                    if(request()->routeIs('admin.pipelines.index')) {
                                                        $activePipelineId = request('pipeline_id') ?? ($pipelines->first()->id ?? null);
                                                        if($activePipelineId == $sp->id) {
                                                            $isSpActive = true;
                                                        }
                                                    }
                                                @endphp
                                                <a class="menu-link {{ $isSpActive ? 'active' : '' }}"
                                                    href="{{ route('admin.pipelines.index', ['pipeline_id' => $sp->id]) }}">
                                                    <i class="fi fi-rr-list"></i>
                                                    <span class="menu-label">{{ $sp->name }}</span>
                                                    @if ($sp->is_paused)
                                                        <i class="fi fi-rr-umbrella-beach vacation-dot"
                                                            title="Vacation mode — follow-ups frozen"></i>
                                                    @endif
                                                </a>
                                            </li>
                                        @endforeach
                                    @endif
                                    @if($masterPipelines->isEmpty() && $nonMasterPipelines->isEmpty())
                                        @foreach ($pipelines as $p)
                                            <li class="menu-item">
                                                @php
                                                    $isActive = false;
                                                    if(request()->routeIs('admin.pipelines.index')) {
                                                        $activePipelineId = request('pipeline_id') ?? ($pipelines->first()->id ?? null);
                                                        if($activePipelineId == $p->id) {
                                                            $isActive = true;
                                                        }
                                                    }
                                                @endphp
                                                <a class="menu-link {{ $isActive ? 'active' : '' }}"
                                                    href="{{ route('admin.pipelines.index', ['pipeline_id' => $p->id]) }}">
                                                    <i class="fi fi-rr-list"></i>
                                                    <span class="menu-label">{{ $p->name }}</span>
                                                </a>
                                            </li>
                                        @endforeach
                                    @endif
                                @else
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.pipelines.*') ? 'active' : '' }}" href="{{ route('admin.pipelines.index') }}">
                                            <i class="fi fi-rr-list"></i>
                                            <span class="menu-label">Pipeline</span>
                                        </a>
                                    </li>
                                @endisset
                                @include('pro.partials.pipeline-menu')
                            </ul>
                        </nav>
                    </div>
                    @endcan

                    @include('social.partials.chats-pane')

                    <div class="tab-pane fade {{ request()->routeIs('admin.followup.*') ? 'show active' : '' }}" id="followupTab" role="tabpanel" tabindex="0">
                        <nav class="app-navbar" data-simplebar>
                            <ul class="side-menubar">
                                <li class="menu-heading">
                                    <span class="menu-label">Follow Up</span>
                                </li>
                                <li class="menu-item">
                                    <a class="menu-link {{ request()->routeIs('admin.followup.scheduled*') ? 'active' : '' }}" href="{{ route('admin.followup.scheduled') }}">
                                        <i class="fi fi-rr-calendar"></i>
                                        <span class="menu-label">Calendar</span>
                                    </a>
                                </li>
                            </ul>
                        </nav>
                    </div>

                    @can('pipeline.automation.view')
                    <div class="tab-pane fade {{ request()->routeIs('admin.automation-overview.*') ? 'show active' : '' }}" id="automationTab" role="tabpanel" tabindex="0">
                        <nav class="app-navbar" data-simplebar>
                            <ul class="side-menubar">
                                <li class="menu-heading">
                                    <span class="menu-label">Pipeline Automation</span>
                                </li>
                                @isset($pipelines)
                                    @foreach($pipelines->where('is_master', true) as $p)
                                    @php
                                        $isAutoActive = false;
                                        if (request()->routeIs('admin.automation-overview.*')) {
                                            $activePipelineId = request('pipeline_id') ?? ($pipelines->firstWhere('is_master', true)->id ?? $pipelines->first()->id ?? null);
                                            if ($activePipelineId == $p->id) $isAutoActive = true;
                                        }
                                    @endphp
                                    <li class="menu-item">
                                        <a class="menu-link {{ $isAutoActive ? 'active' : '' }}"
                                            href="{{ route('admin.automation-overview.index', ['pipeline_id' => $p->id]) }}">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="flex-shrink:0;min-width:16px;">
                                                <path d="M2 5C2 3.89543 2.89543 3 4 3H8C9.10457 3 10 3.89543 10 5V9H14V7C14 5.89543 14.8954 5 16 5H20C21.1046 5 22 5.89543 22 7V11C22 12.1046 21.1046 13 20 13H16C14.8954 13 14 12.1046 14 11V11H10V19C10 20.1046 9.10457 21 8 21H4C2.89543 21 2 20.1046 2 19V5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                                                <path d="M5 8H7M17 8H19" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                            </svg>
                                            <span class="menu-label">{{ $p->name }}</span>
                                        </a>
                                    </li>
                                    @endforeach
                                @else
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.automation-overview.*') ? 'active' : '' }}"
                                            href="{{ route('admin.automation-overview.index') }}">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="flex-shrink:0;min-width:16px;">
                                                <path d="M2 5C2 3.89543 2.89543 3 4 3H8C9.10457 3 10 3.89543 10 5V9H14V7C14 5.89543 14.8954 5 16 5H20C21.1046 5 22 5.89543 22 7V11C22 12.1046 21.1046 13 20 13H16C14.8954 13 14 12.1046 14 11V11H10V19C10 20.1046 9.10457 21 8 21H4C2.89543 21 2 20.1046 2 19V5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                                                <path d="M5 8H7M17 8H19" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                            </svg>
                                            <span class="menu-label">Overview</span>
                                        </a>
                                    </li>
                                @endisset
                            </ul>
                        </nav>
                    </div>
                    @endcan


                    @can('profile.view')
                        <div class="tab-pane fade profile-tab" id="profileTab" role="tabpanel" tabindex="0">
                            <nav class="app-navbar" data-simplebar>
                                <ul class="side-menubar">
                                    <li class="menu-heading">
                                        <span class="menu-label">Profile</span>
                                    </li>
                                    <li class="menu-item">
                                        <a class="menu-link" href="{{ route('admin.profile.index') }}" role="button">
                                            <i class="fi fi-rr-user"></i>
                                            <span class="menu-label">My Profile</span>
                                        </a>
                                    </li>
                                </ul>
                            </nav>
                        </div>
                    @endcan

                    @canany(['role.view', 'user.view', 'email_marketing.view', 'formula.rule.view'])
                        <div class="tab-pane fade {{ request()->routeIs('admin.roles.*') || request()->routeIs('admin.users.*') || request()->routeIs('admin.tags.*') || request()->routeIs('admin.call-outcome-types.*') || request()->routeIs('admin.followup.setup*') || request()->routeIs('admin.followup.type*') || request()->routeIs('admin.whatsapp.followup.*') || request()->routeIs('admin.connect-websites.*') || request()->routeIs('admin.whatsapp-accounts.*') || request()->routeIs('admin.formula-rules.*') || request()->routeIs('admin.stage-change-rules.*') || request()->routeIs('admin.reply-automations.*') || request()->routeIs('leadmail.*') ? 'show active' : '' }}" id="settingsTab" role="tabpanel" tabindex="0">
                            <nav class="app-navbar" data-simplebar>
                                <ul class="side-menubar">
                                    @canany(['role.view', 'user.view'])
                                    <li class="menu-heading">
                                        <span class="menu-label">User</span>
                                    </li>
                                    @endcanany
                                    @can('role.view')
                                        <li class="menu-item">
                                            <a class="menu-link {{ request()->routeIs('admin.roles.*') ? 'active' : '' }}" href="{{ route('admin.roles.index') }}" role="button">
                                                <i class="fi fi-rr-shield-check"></i>
                                                <span class="menu-label">Roles & Permissions</span>
                                            </a>
                                        </li>
                                    @endcan
                                    @can('user.view')
                                        <li class="menu-item">
                                            <a class="menu-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}" role="button">
                                                <i class="fi fi-rr-employee-man"></i>
                                                <span class="menu-label">User Management</span>
                                            </a>
                                        </li>
                                    @endcan
                                    @if(auth()->check() && (auth()->user()->admin_id === null || auth()->user()->admin_id === auth()->id()))
                                        <li class="menu-item">
                                            <a class="menu-link {{ request()->routeIs('admin.tags.*') ? 'active' : '' }}" href="{{ route('admin.tags.index') }}" role="button">
                                                <i class="fi fi-rr-tags"></i>
                                                <span class="menu-label">Tag Management</span>
                                            </a>
                                        </li>
                                    @endif
                                    @canany(['role.view', 'user.view'])
                                    <li>
                                        <div class="menu-divider"></div>
                                    </li>
                                     <li class="menu-heading">
                                        <span class="menu-label">Call Followup</span>
                                    </li>
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.followup.setup*') ? 'active' : '' }}" href="{{ route('admin.followup.setup') }}">
                                            <i class="fi fi-rr-settings-sliders"></i>
                                            <span class="menu-label">Defualt Followup Setup</span>
                                       </a>
                                    </li>
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.followup.type*') ? 'active' : '' }}" href="{{ route('admin.followup.type') }}">
                                            <i class="fi fi-rr-list-check"></i>
                                            <span class="menu-label">Report Type</span>
                                       </a>
                                    </li>
                                    <li>
                                        <div class="menu-divider"></div>
                                    </li>
                                     <li class="menu-heading">
                                        <span class="menu-label">Whatsapp Followup</span>
                                    </li>
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.whatsapp.followup.setup') ? 'active' : '' }}" href="{{ route('admin.whatsapp.followup.setup') }}">
                                            <i class="fi fi-rr-settings-sliders"></i>
                                            <span class="menu-label">Defualt Followup Setup</span>
                                       </a>
                                    </li>

                                     <li>
                                        <div class="menu-divider"></div>
                                    </li>
                                    
                                    @endcanany

                                    @can('email_marketing.view')
                                    <li class="menu-heading">
                                        <span class="menu-label">Connect Website</span>
                                    </li>
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.connect-websites.*') ? 'active' : '' }}" href="{{ route('admin.connect-websites.index') }}">
                                            <i class="fi fi-rr-envelope"></i>
                                            <span class="menu-label">Email Marketing</span>
                                        </a>
                                    </li>
                                    @endcan

                                    @can('website_integration.view')
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.website-integrations.*') ? 'active' : '' }}" href="{{ route('admin.website-integrations.index') }}">
                                            <i class="fi fi-rr-shopping-cart"></i>
                                            <span class="menu-label">Website Integrations</span>
                                        </a>
                                    </li>
                                    @endcan

                                    @canany(['role.view', 'user.view'])
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.whatsapp-accounts.*') ? 'active' : '' }}" href="{{ route('admin.whatsapp-accounts.index') }}">
                                            <i class="fi fi-rr-comment-dots"></i>
                                            <span class="menu-label">WhatsApp Accounts</span>
                                        </a>
                                    </li>
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('leadmail.accounts.*') ? 'active' : '' }}" href="{{ route('leadmail.accounts.index') }}">
                                            <i class="fi fi-rr-envelope"></i>
                                            <span class="menu-label">Email Accounts</span>
                                        </a>
                                    </li>
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('leadmail.templates.*') ? 'active' : '' }}" href="{{ route('leadmail.templates.index') }}">
                                            <i class="fi fi-rr-document"></i>
                                            <span class="menu-label">Email Templates</span>
                                        </a>
                                    </li>
                                    @endcanany

                                    @canany(['role.view', 'user.view', 'formula.rule.view'])
                                    <li>
                                        <div class="menu-divider"></div>
                                    </li>
                                    <li class="menu-heading">
                                        <span class="menu-label">Rules</span>
                                    </li>
                                    @endcanany
                                    @can('formula.rule.view')
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.formula-rules.*') ? 'active' : '' }}" href="{{ route('admin.formula-rules.index') }}">
                                            <i class="fi fi-rr-diagram-project"></i>
                                            <span class="menu-label">Submission Rules</span>
                                        </a>
                                    </li>
                                    @endcan
                                    @canany(['role.view', 'user.view'])
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.stage-change-rules.*') ? 'active' : '' }}" href="{{ route('admin.stage-change-rules.index') }}">
                                            <i class="fi fi-rr-shuffle"></i>
                                            <span class="menu-label">Stage Change Rules</span>
                                        </a>
                                    </li>
                                    @endcanany

                                    @canany(['reply_automation.view', 'role.view', 'user.view'])
                                    <li>
                                        <div class="menu-divider"></div>
                                    </li>
                                    <li class="menu-heading">
                                        <span class="menu-label">Reply Automation</span>
                                    </li>
                                    <li class="menu-item">
                                        {{-- Font Awesome, not uicons: no uicons-brands stylesheet is loaded,
                                             so fi-brands-whatsapp renders as a blank square.
                                             The library's routes sit under this prefix too, so they are
                                             excluded from the active test: main.js keeps only the FIRST
                                             server-marked active link, which would otherwise always be
                                             this one, leaving WhatsApp Library unhighlighted on its own page. --}}
                                        <a class="menu-link {{ request()->routeIs('admin.reply-automations.*') && ! request()->routeIs('admin.reply-automations.messages*') ? 'active' : '' }}" href="{{ route('admin.reply-automations.index') }}">
                                            <i class="fab fa-whatsapp"></i>
                                            <span class="menu-label">WhatsApp Rules</span>
                                        </a>
                                    </li>
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.reply-automations.messages*') ? 'active' : '' }}" href="{{ route('admin.reply-automations.messages') }}">
                                            <i class="fi fi-rr-comment-alt"></i>
                                            <span class="menu-label">WhatsApp Library</span>
                                        </a>
                                    </li>
                                    @endcanany

                                </ul>
                            </nav>
                        </div>
                    @endcanany

                    @canany(['bulk_sms.view', 'bulk_whatsapp.view', 'bulk_email.view', 'sms.view'])
                        <div class="tab-pane fade {{ request()->routeIs('admin.bulk-action.*') || request()->routeIs('admin.sms-template.*') || request()->routeIs('admin.sms-provider.*') ? 'show active' : '' }}" id="bulkActionTab" role="tabpanel" tabindex="0">
                            <nav class="app-navbar" data-simplebar>
                                <ul class="side-menubar">
                                    @can('sms.view')
                                    <li class="menu-heading">
                                        <span class="menu-label">Template</span>
                                    </li>
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.sms-template.*') ? 'active' : '' }}" href="{{ route('admin.sms-template.index') }}">
                                            <i class="fi fi-rr-document"></i>
                                            <span class="menu-label">SMS Template</span>
                                        </a>
                                    </li>
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.sms-provider.*') ? 'active' : '' }}" href="{{ route('admin.sms-provider.index') }}">
                                            <i class="fi fi-rr-signal-alt"></i>
                                            <span class="menu-label">SMS Provider</span>
                                        </a>
                                    </li>
                                    @endcan
                                    @canany(['bulk_sms.view', 'bulk_whatsapp.view', 'bulk_email.view'])
                                    @can('sms.view')
                                    <li>
                                        <div class="menu-divider"></div>
                                    </li>
                                    @endcan
                                    <li class="menu-heading">
                                        <span class="menu-label">Bulk Action</span>
                                    </li>
                                    @can('bulk_sms.view')
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.bulk-action.sms') ? 'active' : '' }}" href="{{ route('admin.bulk-action.sms') }}">
                                            <i class="fi fi-rr-comment-sms"></i>
                                            <span class="menu-label">Bulk SMS</span>
                                        </a>
                                    </li>
                                    @endcan
                                    @can('bulk_whatsapp.view')
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.bulk-action.whatsapp') ? 'active' : '' }}" href="{{ route('admin.bulk-action.whatsapp') }}">
                                            <i class="fab fa-whatsapp"></i>
                                            <span class="menu-label">Bulk WhatsApp</span>
                                        </a>
                                    </li>
                                    @endcan
                                    @can('bulk_email.view')
                                    <li class="menu-item">
                                        <a class="menu-link {{ request()->routeIs('admin.bulk-action.email') ? 'active' : '' }}" href="{{ route('admin.bulk-action.email') }}">
                                            <i class="fi fi-rr-envelope"></i>
                                            <span class="menu-label">Bulk Email</span>
                                        </a>
                                    </li>
                                    @endcan
                                    @endcanany
                                </ul>
                            </nav>
                        </div>
                    @endcanany

                </div>

            </div>
        </div>
    </aside>
    <!-- end::SetuCRM Sidebar Menu -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const addPipelineBtn = document.getElementById('addPipelineBtn');
            const addPipelineForm = document.getElementById('addPipelineForm');
            const createPipelineBtn = document.getElementById('createPipelineBtn');
            const pipelineNameInput = document.getElementById('pipelineName');
            const pipelineNameError = document.getElementById('pipelineNameError');
            const responsiblesSelect = document.getElementById('pipelineResponsibles');
            const responsiblesError = document.getElementById('pipelineResponsiblesError');
            let pipelineNameAutoFilled = true;

            const $responsibles = (typeof window.jQuery !== 'undefined' && responsiblesSelect)
                ? window.jQuery(responsiblesSelect)
                : null;

            const escapeHtml = (s) => String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#039;');

            const getInitials = (name) => {
                const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
                if (parts.length === 0) return '?';
                if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
                return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
            };

            if ($responsibles && typeof $responsibles.select2 === 'function') {
                const formatResult = (state) => {
                    if (!state.id) return state.text;
                    const el = state.element;
                    const name = (el && el.getAttribute('data-name')) || state.text;
                    const email = (el && el.getAttribute('data-email')) || '';
                    const initials = getInitials(name);
                    const emailHtml = email
                        ? '<span class="pr-email">' + escapeHtml(email) + '</span>'
                        : '';
                    return window.jQuery(
                        '<span class="pr-result">' +
                            '<span class="pr-avatar">' + escapeHtml(initials) + '</span>' +
                            '<span class="pr-meta">' +
                                '<span class="pr-name">' + escapeHtml(name) + '</span>' +
                                emailHtml +
                            '</span>' +
                        '</span>'
                    );
                };

                const formatSelection = (state) => {
                    if (!state.id) return state.text;
                    const el = state.element;
                    const name = (el && el.getAttribute('data-name')) || state.text;
                    const initials = getInitials(name);
                    return window.jQuery(
                        '<span class="d-inline-flex align-items-center gap-1">' +
                            '<span class="pr-avatar">' + escapeHtml(initials) + '</span>' +
                            '<span class="pr-name">' + escapeHtml(name) + '</span>' +
                        '</span>'
                    );
                };

                const customMatcher = (params, data) => {
                    if (window.jQuery.trim(params.term) === '') return data;
                    if (typeof data.text === 'undefined') return null;
                    const term = params.term.toLowerCase();
                    const el = data.element;
                    const name = ((el && el.getAttribute('data-name')) || data.text || '').toLowerCase();
                    const email = ((el && el.getAttribute('data-email')) || '').toLowerCase();
                    if (name.indexOf(term) > -1 || email.indexOf(term) > -1) return data;
                    return null;
                };

                $responsibles.select2({
                    placeholder: 'Search & select user...',
                    width: '100%',
                    allowClear: true,
                    dropdownParent: $responsibles.parent(),
                    dropdownCssClass: 'select2-container--pipeline-responsibles',
                    containerCssClass: 'select2-container--pipeline-responsibles',
                    templateResult: formatResult,
                    templateSelection: formatSelection,
                    matcher: customMatcher,
                    escapeMarkup: (m) => m,
                });

                $responsibles.on('change', function() {
                    const val = $responsibles.val();
                    if (!val) return;
                    const opt = responsiblesSelect.querySelector('option[value="' + val + '"]');
                    const name = (opt && opt.getAttribute('data-name')) || '';
                    const firstName = String(name).trim().split(/\s+/)[0] || '';
                    if (pipelineNameInput && firstName && (pipelineNameAutoFilled || !pipelineNameInput.value.trim())) {
                        pipelineNameInput.value = firstName + "'s Pipeline";
                        pipelineNameAutoFilled = true;
                    }
                });
            }

            if (pipelineNameInput) {
                pipelineNameInput.addEventListener('input', function() {
                    pipelineNameAutoFilled = false;
                });
            }

            if (addPipelineBtn && addPipelineForm) {
                addPipelineBtn.addEventListener('click', function() {
                    if (addPipelineForm.classList.contains('d-none')) {
                        addPipelineForm.classList.remove('d-none');
                        if ($responsibles && typeof $responsibles.select2 === 'function') {
                            $responsibles.select2('open');
                        } else if (responsiblesSelect) {
                            responsiblesSelect.focus();
                        }
                    } else {
                        addPipelineForm.classList.add('d-none');
                    }
                });
            }

            const addSubPipelineSidebarBtn = document.getElementById('addSubPipelineSidebarBtn');
            if (addSubPipelineSidebarBtn) {
                addSubPipelineSidebarBtn.addEventListener('click', function() {
                    const modalEl = document.getElementById('addSubPipelineModal');
                    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                        window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    } else {
                        window.location.href = '{{ route('admin.pipelines.index') }}?open_sub_pipeline=1';
                    }
                });
            }

            if (createPipelineBtn) {
                createPipelineBtn.addEventListener('click', function() {
                    const name = pipelineNameInput.value;

                    // Clear previous errors
                    if (pipelineNameError) pipelineNameError.textContent = '';
                    if (responsiblesError) responsiblesError.textContent = '';
                    if (pipelineNameInput) pipelineNameInput.classList.remove('is-invalid');
                    const isMasterErrorEl = document.getElementById('pipelineIsMasterError');
                    if (isMasterErrorEl) isMasterErrorEl.textContent = '';

                    let responsibles = [];
                    if ($responsibles && typeof $responsibles.val === 'function') {
                        const val = $responsibles.val();
                        if (val) {
                            const id = parseInt(val, 10);
                            if (!isNaN(id)) responsibles = [id];
                        }
                    } else if (responsiblesSelect && responsiblesSelect.value) {
                        const id = parseInt(responsiblesSelect.value, 10);
                        if (!isNaN(id)) responsibles = [id];
                    }

                    fetch('{{ route('admin.pipelines.store') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({
                                name: name,
                                responsibles: responsibles,
                                is_master: !!(document.getElementById('pipelineIsMaster') && document.getElementById('pipelineIsMaster').checked)
                            })
                        })
                        .then(response => {
                            if (response.status === 422) {
                                return response.json().then(err => { throw err; });
                            }
                            if (!response.ok) {
                                throw new Error('Something went wrong');
                            }
                            return response.json();
                        })
                        .then(data => {
                            if (data.success) {
                                window.location.href = data.redirect_url;
                            } else {
                                alert(data.message);
                            }
                        })
                        .catch(error => {
                            if (error.errors) {
                                if (error.errors.name && pipelineNameError && pipelineNameInput) {
                                    pipelineNameError.textContent = error.errors.name[0];
                                    pipelineNameInput.classList.add('is-invalid');
                                }
                                const isMasterError = document.getElementById('pipelineIsMasterError');
                                if (error.errors.is_master && isMasterError) {
                                    isMasterError.textContent = error.errors.is_master[0];
                                }
                                if (responsiblesError) {
                                    if (error.errors.responsibles) {
                                        responsiblesError.textContent = error.errors.responsibles[0];
                                    } else {
                                        Object.keys(error.errors).forEach(key => {
                                            if (key.startsWith('responsibles.')) {
                                                responsiblesError.textContent = 'Please select valid users.';
                                            }
                                        });
                                    }
                                }
                            } else {
                                console.error('Error:', error);
                                alert(error.message || 'Failed to create pipeline');
                            }
                        });
                });

                pipelineNameInput.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        createPipelineBtn.click();
                    }
                });
            }

            const cancelPipelineBtn = document.getElementById('cancelPipelineBtn');
            if (cancelPipelineBtn) {
                cancelPipelineBtn.addEventListener('click', function() {
                    addPipelineForm.classList.add('d-none');
                    if (pipelineNameInput) pipelineNameInput.value = '';
                    pipelineNameAutoFilled = true;
                    const isMasterCb = document.getElementById('pipelineIsMaster');
                    if (isMasterCb) isMasterCb.checked = false;
                    if ($responsibles && typeof $responsibles.val === 'function') {
                        $responsibles.val(null).trigger('change');
                    } else if (responsiblesSelect) {
                        responsiblesSelect.value = '';
                    }
                });
            }
        });
    </script>
