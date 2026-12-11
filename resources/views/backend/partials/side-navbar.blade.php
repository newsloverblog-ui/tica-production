<div class="sidebar sidebar-style-2"
    data-background-color="white">
    <div class="sidebar-wrapper scrollbar scrollbar-inner">
        <div class="sidebar-content">
            @php
                $adminUser = Auth::guard('admin')->user();
                $adminDisplayName = trim(($adminUser->first_name ?? '') . ' ' . ($adminUser->last_name ?? ''));
                $adminDisplayName = $adminDisplayName !== '' ? $adminDisplayName : ($adminUser->username ?? __('Administrator'));
                $adminNameParts = preg_split('/\s+/', $adminDisplayName, -1, PREG_SPLIT_NO_EMPTY);
                $adminInitials = '';
                foreach (array_slice($adminNameParts ?: [], 0, 2) as $adminNamePart) {
                    $adminInitials .= mb_strtoupper(mb_substr($adminNamePart, 0, 1));
                }
                $adminRoleLabel = is_null($roleInfo) ? __('Super Admin') : $roleInfo->name;
                $adminAvatarPath = !empty($adminUser->image)
                    ? 'assets/admin/img/admins/' . $adminUser->image
                    : null;
            @endphp

            <details class="tica-admin-account{{ request()->routeIs('admin.edit_profile', 'admin.change_password') ? ' is-current' : '' }}">
                <summary aria-label="{{ __('Open admin account menu') }}">
                    <span class="tica-admin-account-avatar" aria-hidden="true">
                        <span>{{ $adminInitials ?: 'TA' }}</span>
                        @if ($adminAvatarPath)
                            <img src="{{ asset($adminAvatarPath) }}" alt=""
                                onerror="this.remove()">
                        @endif
                    </span>
                    <span class="tica-admin-account-copy">
                        <strong>{{ $adminDisplayName }}</strong>
                        <small>{{ $adminRoleLabel }}</small>
                    </span>
                    <svg class="tica-admin-account-chevron" viewBox="0 0 20 20" aria-hidden="true">
                        <path d="m6 8 4 4 4-4"></path>
                    </svg>
                </summary>

                <div class="tica-admin-account-menu">
                    <a href="{{ route('admin.edit_profile') }}">
                        <i class="fal fa-user-edit" aria-hidden="true"></i>
                        <span>{{ __('Edit profile') }}</span>
                    </a>
                    <a href="{{ route('admin.change_password') }}">
                        <i class="fal fa-lock" aria-hidden="true"></i>
                        <span>{{ __('Change password') }}</span>
                    </a>
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button type="submit">
                            <i class="fal fa-sign-out-alt" aria-hidden="true"></i>
                            <span>{{ __('Log out') }}</span>
                        </button>
                    </form>
                </div>
            </details>

            <form class="tica-admin-sidebar-search" action="" onsubmit="return false" role="search">
                <label class="sr-only" for="tica-admin-section-search">{{ __('Find an admin section') }}</label>
                <i class="fal fa-search" aria-hidden="true"></i>
                <input id="tica-admin-section-search" name="term" type="search" class="form-control sidebar-search ltr"
                    placeholder="{{ __('Find a section') }}" autocomplete="off" aria-autocomplete="list"
                    aria-controls="tica-admin-search-results" aria-expanded="false">
                <div class="tica-admin-sidebar-search-results" id="tica-admin-search-results" role="listbox"
                    aria-label="{{ __('Matching admin sections') }}" hidden></div>
            </form>

            @php
                $adminNav = new \App\Support\AdminNavigation($adminUser, $defaultLang->code ?? null);
                $isActive = [\App\Support\AdminNavigation::class, 'isActive'];
                $isMenuActive = [\App\Support\AdminNavigation::class, 'isMenuActive'];
            @endphp

            {{-- Every link comes from App\Support\AdminNavigation and is only shown
                 when this admin's role can open it. Settings pages live in the
                 Settings control center. --}}
            <ul class="nav nav-primary">
                @foreach ($adminNav->sidebar() as $group)
                    @if ($group['label'])
                        <li class="nav-section"><span class="text-section">{{ __($group['label']) }}</span></li>
                    @elseif (!empty($group['rule']))
                        <li class="nav-rule" role="separator" aria-hidden="true"></li>
                    @endif
                    @foreach ($group['items'] as $item)
                        @if (isset($item['children']))
                            @php $open = $isMenuActive($item); @endphp
                            <li class="nav-item{{ $open ? ' active submenu' : '' }}">
                                <a data-toggle="collapse" href="#{{ $item['id'] }}" aria-expanded="{{ $open ? 'true' : 'false' }}">
                                    <i class="fal {{ $item['icon'] }}" aria-hidden="true"></i>
                                    <p>{{ __($item['label']) }}</p>
                                    <span class="caret"></span>
                                </a>
                                <div id="{{ $item['id'] }}" class="collapse{{ $open ? ' show' : '' }}">
                                    <ul class="nav nav-collapse">
                                        @foreach ($item['children'] as $child)
                                            <li class="{{ $isActive($child) ? 'active' : '' }}">
                                                <a href="{{ $child['url'] }}"@if ($isActive($child)) aria-current="page"@endif>
                                                    <span class="sub-item">{{ __($child['label']) }}</span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </li>
                        @else
                            <li class="nav-item{{ $isActive($item) ? ' active' : '' }}">
                                <a href="{{ $item['url'] }}"@if ($isActive($item)) aria-current="page"@endif>
                                    <i class="fal {{ $item['icon'] }}" aria-hidden="true"></i>
                                    <p>{{ __($item['label']) }}</p>
                                </a>
                            </li>
                        @endif
                    @endforeach
                @endforeach
            </ul>

            {{-- Settings pages are not in the sidebar, but the sidebar search still finds them. --}}
            <ul class="tica-admin-search-only" data-search-parent="{{ __('Settings') }}" hidden>
                @foreach ($adminNav->controlCenter() as $settingsGroup)
                    @foreach ($settingsGroup['items'] as $setting)
                        <li><a href="{{ $setting['url'] }}" tabindex="-1"><span class="sub-item">{{ __($setting['label']) }}</span></a></li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    </div>
</div>
