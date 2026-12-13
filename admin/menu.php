<?php if (!defined('__TYPECHO_ADMIN__')) exit; ?>
<?php
// 配置获取网站标题
$options = Typecho_Widget::widget('Widget_Options');
$title = trim($options->title);

// 统一菜单配置：[分组标题 => [[文件名, 图标, 标题, 最低权限组], ...]]
$menuConfig = [
    '撰写' => [
        ['write-post.php', 'fa-pen-fancy', '撰写文章', 'contributor'],
        ['write-page.php', 'fa-file-alt', '创建页面', 'editor'],
    ],
    '管理' => [
        ['manage-posts.php', 'fa-layer-group', '文章', 'contributor'],
        ['manage-pages.php', 'fa-file', '页面', 'editor'],
        ['manage-comments.php', 'fa-comments', '评论', 'editor'],
        ['manage-medias.php', 'fa-images', '文件', 'editor'],
    ],
    '数据' => [
        ['manage-categories.php', 'fa-folder', '分类', 'editor'],
        ['manage-tags.php', 'fa-tags', '标签', 'editor'],
        ['manage-users.php', 'fa-users', '用户', 'administrator'],
    ],
    '系统' => [
        ['themes.php', 'fa-paint-brush', '外观', 'administrator'],
        ['plugins.php', 'fa-plug', '插件', 'administrator'],
        ['backup.php', 'fa-download', '备份', 'administrator'],
        // 设置是直链：四个子页与设置页顶部的 tab 重复，折叠展开后还会把底部项推出视窗
        ['options-general.php', 'fa-cog', '设置', 'administrator'],
    ],
];

// 设置的四个子页：落在其中任何一页，侧栏的「设置」都算选中
$settingsPages = ['options-general.php', 'options-discussion.php', 'options-reading.php', 'options-permalink.php'];
// 当前页文件名：$menu->current 在不同 Typecho 版本/路由下可能是 slug 而非文件名，
// 统一用 SCRIPT_NAME 判断，避免侧栏选中态时有时无。
$currentFile = basename(strval($_SERVER['SCRIPT_NAME']));
$inSettingsPage = in_array($currentFile, $settingsPages, true);

// 只读演示账号：不显示「撰写」分组 —— 点进去也会被 common.php 的只读拦截挡掉
if (defined('MOFLOW_READONLY') && MOFLOW_READONLY) {
    unset($menuConfig['撰写']);
}

// 按权限过滤，仅保留用户可访问的分组与项目
$visibleMenu = [];
foreach ($menuConfig as $label => $items) {
    $visibleMenu[$label] = array_values(array_filter($items, fn($item) => $user->pass($item[3], true)));
}
$visibleMenu = array_filter($visibleMenu);

// 当前页是否就是这个菜单文件
$isActiveFile = function (string $file) use ($currentFile, $inSettingsPage): bool {
    return $currentFile === $file || ($file === 'options-general.php' && $inSettingsPage);
};

// 渲染一个菜单项。选中态用 aria-current 表达（皮肤和读屏都认它），$label 需已转义
$renderItem = function (string $href, string $icon, string $label, bool $active) { ?>
<li>
    <a href="<?php echo $href; ?>"<?php if ($active) echo ' aria-current="page"'; ?> class="flex items-center px-3 py-2 transition-colors">
        <i class="fas <?php echo $icon; ?> w-5 text-center mr-3 text-sm"></i>
        <span class="sidebar-text"><?php echo $label; ?></span>
    </a>
</li>
<?php };

// 是否处于拓展页面
$isExtendPage = isset($isExtendPage) ? $isExtendPage : false;
?>
<?php if(!$isExtendPage): ?>
<!-- Sidebar -->
<aside class="w-64 border-r flex-shrink-0 flex flex-col transition-transform duration-300 transform -translate-x-full md:translate-x-0 fixed md:relative z-20 h-full" id="sidebar" aria-label="<?php _e('站内菜单'); ?>">
    <div class="h-16 flex items-center justify-between border-b">
        <h1 class="text-xl font-bold flex items-center" data-mark="<?php echo htmlspecialchars(mb_substr($title ?: 'BooAdmin', 0, 1, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>">
            <span class="sidebar-text tracking-tight" title="<?php echo htmlspecialchars($title ?: 'BooAdmin'); ?>"><?php echo htmlspecialchars(mb_strimwidth($title ?: 'BooAdmin', 0, 15, '...'), ENT_QUOTES, 'UTF-8'); ?></span>
            <?php // 手机抽屉显示这个标题，品牌块只在桌面侧栏显示（皮肤 21 节切换） ?>
            <span class="drawer-title"><?php _e('站内菜单'); ?></span>
        </h1>
        <button id="sidebar-toggle" class="md:hidden" aria-label="<?php _e('关闭菜单'); ?>">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
        </button>
    </div>

    <nav class="flex-1 overflow-y-auto py-4 custom-scrollbar" aria-label="<?php _e('主导航'); ?>">
        <ul class="space-y-1 px-3">
            <?php $renderItem($options->adminUrl('index.php', true), 'fa-tachometer-alt', htmlspecialchars(_t('控制台'), ENT_QUOTES, 'UTF-8'), in_array($currentFile, ['index.php', ''], true)); ?>

            <?php foreach ($visibleMenu as $sectionLabel => $sectionItems):
                if ($sectionLabel === '系统') continue; ?>
            <li class="mt-5 mb-2 px-3 text-xs font-bold uppercase tracking-wider sidebar-text"><?php _e($sectionLabel); ?></li>
            <?php foreach ($sectionItems as $item):
                $renderItem($options->adminUrl($item[0], true), $item[1], htmlspecialchars(_t($item[2]), ENT_QUOTES, 'UTF-8'), $isActiveFile($item[0])); ?>
            <?php endforeach; ?>
            <?php endforeach; ?>

            <!-- Dynamic Plugin Menu Items -->
            <?php
            // 捕获原始菜单输出
            ob_start();
            $menu->output();
            $menuOutput = ob_get_clean();

            /**
             * 扩展菜单图标映射。
             *
             * 历史上所有插件面板一律显示 fa-dice-d6，IP 归属与 Passkey 这类
             * 常用配套插件毫无辨识度。这里按 panel 参数/菜单文案匹配语义图标，
             * 并提供插件钩子，第三方插件可自行注册图标而无需改动主题。
             *
             * 规则值为 [匹配片段(不区分大小写), fontawesome 图标类]。
             */
            $panelIconRules = [
                ['IPLocation',       'fa-location-dot'],
                ['IP 归属地',        'fa-location-dot'],
                ['Passkey',          'fa-fingerprint'],
                ['通行密钥',          'fa-fingerprint'],
                ['Passport',         'fa-key'],
                ['密码找回',          'fa-key'],
            ];
            /** 允许插件追加/覆盖规则：admin/menu.php:panelIconRules */
            $panelIconRules = \Typecho\Plugin::factory('admin/menu.php')->filter('panelIconRules', $panelIconRules);

            /** @param string $href @param string $text */
            $resolvePanelIcon = function ($href, $text) use ($panelIconRules) {
                $haystack = $href . ' ' . $text;
                foreach ($panelIconRules as $rule) {
                    if (isset($rule[0], $rule[1]) && stripos($haystack, (string) $rule[0]) !== false) {
                        // 图标类只允许字母数字与连字符，避免选择器/属性注入
                        $icon = preg_replace('/[^a-zA-Z0-9-]/', '', (string) $rule[1]);
                        return $icon !== '' ? $icon : 'fa-puzzle-piece';
                    }
                }
                return 'fa-puzzle-piece';
            };

            // 使用 DOMDocument 解析菜单
            if (!empty($menuOutput)) {
                $dom = new DOMDocument();
                @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $menuOutput, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
                $xpath = new DOMXPath($dom);

                // 查找所有带有 extending.php 的链接（插件菜单）
                $pluginLinks = $xpath->query('//a[contains(@href, "extending.php")]');

                if ($pluginLinks->length > 0) {
                    echo '<li class="mt-5 mb-2 px-3 text-xs font-bold uppercase tracking-wider sidebar-text">';
                    _e('扩展');
                    echo '</li>';

                    foreach ($pluginLinks as $link) {
                        $href = $link->getAttribute('href');
                        $text = trim($link->textContent);
                        // $_GET 可能是数组（?panel[]=x）：直接喂给 strpos() 在 PHP 8 会抛
                        // TypeError，整页 500。先收成字符串再比。
                        $panel = isset($_GET['panel']) && is_string($_GET['panel']) ? $_GET['panel'] : '';
                        $isActive = ($panel !== '' && strpos($href, $panel) !== false);
                        $renderItem(htmlspecialchars($href, ENT_QUOTES, 'UTF-8'), $resolvePanelIcon($href, $text), htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), $isActive);
                    }
                }
            }
            ?>

            <!-- System -->
            <?php if (!empty($visibleMenu['系统'])): ?>
            <li class="mt-5 mb-2 px-3 text-xs font-bold uppercase tracking-wider sidebar-text"><?php _e('系统'); ?></li>
            <?php foreach ($visibleMenu['系统'] as $item):
                $renderItem($options->adminUrl($item[0], true), $item[1], htmlspecialchars(_t($item[2]), ENT_QUOTES, 'UTF-8'), $isActiveFile($item[0])); ?>
            <?php endforeach; ?>
            <?php endif; ?>
        </ul>
    </nav>

    <!-- 账号块：固定在当前视窗的左下角（皮肤 27.10 / 27.13）。
         侧栏是 fixed + 视口高，这块沉在侧栏最底，滚到哪儿都在。 -->
    <div class="moflow-rail-account">
        <?php echo getAvatar($user->mail, $user->screenName, 32, 'user-avatar'); ?>
        <p class="moflow-rail-account-text">
            <a href="<?php $options->adminUrl('profile.php'); ?>" class="moflow-rail-user"><?php $user->screenName(); ?></a>
            <span class="moflow-rail-meta">
                <span><?php echo htmlspecialchars(booadminGroupLabel($user->group), ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="moflow-rail-dot" aria-hidden="true">&middot;</span>
                <a href="<?php $options->logoutUrl(); ?>" class="moflow-rail-logout"><?php _e('退出登录'); ?></a>
            </span>
        </p>
        <?php \Typecho\Plugin::factory('admin/menu.php')->call('navBar'); ?>
    </div>
</aside>

<!-- Overlay for mobile sidebar -->
<div id="sidebar-overlay" class="fixed inset-0 z-10 md:hidden" aria-hidden="true"></div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebar-overlay');
    const toggleBtn = document.getElementById('sidebar-toggle');
    const mobileMenuBtn = document.getElementById('mobile-menu-btn'); // 该按钮在各页页头里
    const nav = sidebar.querySelector('nav');
    const SIDEBAR_SCROLL_KEY = 'typecho_sidebar_scroll';
    const isMobile = () => window.innerWidth < 768;
    let lastFocus = null; // 打开抽屉前焦点在哪，关闭时还回去

    // 手机上汉堡按钮的可达性属性：按钮标记在各页页头里重复二十来份，统一在这里补
    if (mobileMenuBtn) {
        mobileMenuBtn.setAttribute('aria-label', '菜单');
        mobileMenuBtn.setAttribute('aria-controls', 'sidebar');
        mobileMenuBtn.setAttribute('aria-expanded', 'false');
    }

    // 收起时整张抽屉不可达：它只是被移出屏幕，里面的链接本来还在 Tab 序列里
    function syncA11y() {
        const closed = isMobile() && sidebar.classList.contains('-translate-x-full');
        sidebar.setAttribute('aria-hidden', closed ? 'true' : 'false');
        if ('inert' in sidebar) {
            sidebar.inert = closed;
        } else {
            // 旧浏览器没有 inert：退而求其次，把里面的可聚焦项移出 Tab 序列
            sidebar.querySelectorAll('a, button').forEach(function (el) {
                if (closed) el.setAttribute('tabindex', '-1');
                else el.removeAttribute('tabindex');
            });
        }
        if (mobileMenuBtn) mobileMenuBtn.setAttribute('aria-expanded', isMobile() && !closed ? 'true' : 'false');
    }

    function openSidebar() {
        lastFocus = document.activeElement;
        // 先解除不可达，焦点才进得去
        sidebar.classList.remove('-translate-x-full');
        syncA11y();
        overlay.classList.remove('hidden');
        document.body.classList.add('sidebar-open');
        restoreScrollPosition();
        if (toggleBtn) toggleBtn.focus();
    }

    function closeSidebar(returnFocus) {
        sidebar.classList.add('-translate-x-full');
        overlay.classList.add('hidden');
        document.body.classList.remove('sidebar-open');
        syncA11y();
        // 焦点回到打开前的位置；触屏点按不一定给按钮焦点，兜底回汉堡按钮
        const target = (lastFocus && lastFocus !== document.body && typeof lastFocus.focus === 'function') ? lastFocus : mobileMenuBtn;
        if (returnFocus && target) target.focus();
    }

    function toggleSidebar() {
        if (sidebar.classList.contains('-translate-x-full')) {
            openSidebar();
        } else {
            closeSidebar(true);
        }
    }

    // 保存滚动位置：桌面端滚的是 nav，手机端皮肤改成了整张 #sidebar 滚动
    function saveScrollPosition() {
        try {
            if (nav) localStorage.setItem(SIDEBAR_SCROLL_KEY, nav.scrollTop);
            localStorage.setItem(SIDEBAR_SCROLL_KEY + '_mobile', sidebar.scrollTop);
        } catch(e) {
            // 忽略 localStorage 错误
        }
    }

    function restoreScrollPosition() {
        try {
            if (isMobile()) {
                const y = parseInt(localStorage.getItem(SIDEBAR_SCROLL_KEY + '_mobile'));
                if (!isNaN(y)) sidebar.scrollTop = y;
            } else if (nav) {
                const y = localStorage.getItem(SIDEBAR_SCROLL_KEY);
                if (y !== null) nav.scrollTop = parseInt(y);
            }
        } catch(e) {
            // 忽略 localStorage 错误
        }
    }

    if (toggleBtn) toggleBtn.addEventListener('click', function() { closeSidebar(true); });
    if (overlay) overlay.addEventListener('click', function() { closeSidebar(true); });
    if (mobileMenuBtn) mobileMenuBtn.addEventListener('click', toggleSidebar);

    // Esc 关闭，焦点回到汉堡按钮
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && isMobile() && !sidebar.classList.contains('-translate-x-full')) {
            closeSidebar(true);
        }
    });

    // 监听滚动事件，保存位置
    if (nav) nav.addEventListener('scroll', saveScrollPosition);
    sidebar.addEventListener('scroll', saveScrollPosition);

    // 移动端初始为收起；桌面端不设 aria-hidden
    syncA11y();

    // 只在跨越 768 断点时处理：手机地址栏收起/展开会反复触发 resize，
    // 每次都 closeSidebar() 会把用户刚打开的抽屉关掉。
    let wasDesktop = !isMobile();
    window.addEventListener('resize', function() {
        const desktop = !isMobile();
        if (desktop === wasDesktop) return;
        wasDesktop = desktop;
        if (desktop) {
            sidebar.classList.remove('-translate-x-full');
            overlay.classList.add('hidden');
            document.body.classList.remove('sidebar-open');
            syncA11y();
        } else {
            closeSidebar(false);
        }
    });

    // bfcache 恢复（后退/前进）时，移动端强制收起抽屉，
    // 避免恢复出「离开时抽屉是打开的」旧状态。
    window.addEventListener('pageshow', function() {
        if (isMobile()) closeSidebar(false);
    });
});
</script>
<?php endif; ?>

<?php if($isExtendPage): ?>
<!-- Extend page top bar -->
<header class="extend-topbar h-16 flex items-center justify-between px-6 z-10 fixed top-0 left-0 right-0">
    <div class="flex items-center">
        <a href="<?php $options->adminUrl('index.php'); ?>" class="extend-topbar-back" title="<?php _e('返回控制台'); ?>">
            <i class="fas fa-arrow-left"></i>
        </a>
        <span class="extend-topbar-divider"></span>
        <h1 class="extend-topbar-title"><?php echo htmlspecialchars($title ?: 'BooAdmin'); ?></h1>
    </div>
    <div class="flex items-center gap-3">
        <div class="extend-topbar-user">
            <?php echo getAvatar($user->mail, $user->screenName, 28, 'extend-topbar-avatar'); ?>
            <div class="extend-topbar-user-info">
                <span class="extend-topbar-username"><?php $user->screenName(); ?></span>
                <span class="extend-topbar-role"><?php echo htmlspecialchars(booadminGroupLabel($user->group), ENT_QUOTES, "UTF-8"); ?></span>
            </div>
        </div>
        <a href="<?php $options->logoutUrl(); ?>" class="extend-topbar-logout" title="<?php _e('登出'); ?>">
            <i class="fas fa-sign-out-alt"></i>
        </a>
    </div>
</header>
<script>
document.body.classList.add('has-extend-topbar');
</script>
<?php endif; ?>


