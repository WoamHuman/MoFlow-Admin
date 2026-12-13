<?php
if (!defined('__DIR__')) {
    define('__DIR__', dirname(__FILE__));
}

define('__TYPECHO_ADMIN__', true);
/* 上游 BooAdmin 基线版本：升级 Typecho 核心或合并 BooAdmin 新版本时以此为对照，不在界面显示 */
define('BOOADMIN_VERSION', '1.3.8');
/* 本项目版本：关于弹层、登录页与静态资源 ?v= 用它，与前台主题同号 */
if (!defined('MOFLOW_ADMIN_VERSION')) {
    define('MOFLOW_ADMIN_VERSION', '2.9.21');
}

/* 后台品牌与仓库地址：页脚、登录页、关于弹层共用这一处，换品牌只改这里 */
if (!defined('MOFLOW_ADMIN_BRAND')) {
    define('MOFLOW_ADMIN_BRAND', 'BooAdmin × MoFlow');
}
if (!defined('MOFLOW_ADMIN_REPO')) {
    define('MOFLOW_ADMIN_REPO', 'https://github.com/WoamHuman/MoFlow');
}

/** 载入配置文件 */
if (!defined('__TYPECHO_ROOT_DIR__') && !@include_once __DIR__ . '/../config.inc.php') {
    file_exists(__DIR__ . '/../install.php') ? header('Location: ../install.php') : print('Missing Config File');
    exit;
}

/** 初始化组件 */
\Widget\Init::alloc();

/** 注册一个初始化插件 */
\Typecho\Plugin::factory('admin/common.php')->call('begin');

\Widget\Options::alloc()->to($options);
\Widget\User::alloc()->to($user);
\Widget\Security::alloc()->to($security);
try {
    \Widget\Menu::alloc()->to($menu);
} catch (\Typecho\Widget\Exception $e) {
    http_response_code(403);
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>BooAdmin - 403 - 您的权限不足</title><style>*{margin:0;padding:0;box-sizing:border-box}body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh}.c{text-align:center;padding:2rem}.code{font-size:6rem;font-weight:700;line-height:1}.msg{font-size:.95rem;margin-top:.75rem}.back{display:inline-block;margin-top:2rem;padding:.5rem 1.25rem;text-decoration:none;font-size:.85rem;transition:background .2s}@media(prefers-color-scheme:dark){body{background:#111;color:#888}.code{color:#333}.msg{color:#666}.back{background:#1a1a1a;color:#888;border:1px solid #333}.back:hover{background:#222}}@media(prefers-color-scheme:light){body{background:#fff;color:#444}.code{color:#ccc}.msg{color:#999}.back{background:#f5f5f5;color:#444;border:1px solid #ddd}.back:hover{background:#eee}}</style></head><body><div class="c"><div class="code">403</div><div class="msg">权限不足，无法访问此页面</div><a class="back" href="' . \Typecho\Common::url('index.php', $options->adminUrl) . '">返回控制台</a></div></body></html>';
    exit;
}

/**
 * 只读演示账号
 *
 * 站点的 options 里填 moflowReadonlyUser（用户名），该账号就能浏览后台所有
 * 列表页，但一切写操作都被拒绝：POST 请求、编辑页（撰写 / 编辑文章与独立页、
 * 分类、附件）以及带 action 参数的查询。
 *
 * 用途是演示站：让人看得见后台长什么样，又改不动任何东西。判定要放在
 * 菜单与各页面 alloc 之前，别让「先建对象再拒绝」留下半截写入。
 */
$moflowReadonlyUser = trim((string) ($options->moflowReadonlyUser ?? ''));
if ($moflowReadonlyUser !== '' && $user->hasLogin() && $user->name === $moflowReadonlyUser) {
    $moflowScript = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    // 这些页面一打开就是在编辑，GET 也不放行
    $moflowEditPages = ['write-post.php', 'write-page.php', 'post.php', 'page.php', 'category.php', 'media.php'];
    $moflowIsWrite = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST'
        || in_array($moflowScript, $moflowEditPages, true)
        || isset($_GET['action']) || isset($_POST['action']);

    if ($moflowIsWrite) {
        // 状态码尽力而为：php -S / 已有输出时可能仍是 200，但页面内容已拦下
        if (!headers_sent()) {
            http_response_code(403);
        }
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>403 - 只读演示账号</title><style>*{margin:0;padding:0;box-sizing:border-box}body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;background:#0f1115;color:#8a8f98}.c{text-align:center;padding:2rem}.code{font-size:5rem;font-weight:700;line-height:1;color:#2a2d34}.msg{font-size:.95rem;margin-top:.75rem}.sub{font-size:.8rem;margin-top:.35rem;opacity:.65}.back{display:inline-block;margin-top:2rem;padding:.5rem 1.25rem;text-decoration:none;font-size:.85rem;color:#d9dce1;background:#1a1d23;border:1px solid #262a31;border-radius:6px}</style></head><body><div class="c"><div class="code">403</div><div class="msg">演示账号只读，不能修改任何内容</div><div class="sub">可以浏览列表与设置页面，新增、编辑、删除均被禁用</div><a class="back" href="' . \Typecho\Common::url('index.php', $options->adminUrl) . '">返回控制台</a></div></body></html>';
        exit;
    }

    // 列表默认看全部：Typecho 用 __typecho_all_posts / __typecho_all_comments
    // 两个 cookie 记「所有 / 我的」偏好，不设的话演示账号看到的是空列表
    foreach (['__typecho_all_posts', '__typecho_all_comments'] as $moflowAllKey) {
        if (!\Typecho\Cookie::get($moflowAllKey)) {
            \Typecho\Cookie::set($moflowAllKey, 'on');
        }
    }

    // 给 menu.php 用：只读账号不显示「撰写」分组
    define('MOFLOW_READONLY', true);
}

/** 初始化上下文 */
$request = $options->request;
$response = $options->response;

/**
 * 扩展页判定
 *
 * extending.php 是插件面板入口：它只 require 插件文件，header.php/menu.php/
 * common-js.php/footer.php 都由插件面板自行 include。因此这里集中判定，
 * 供三个片段共用，避免各处重复用 $_SERVER['REQUEST_URI'] 各自判断。
 *
 * 不依赖 Typecho Request 的具体 API（各版本方法名不一致），
 * 用 REQUEST_URI 并以 SCRIPT_NAME 兜底，兼容 CLI / 重写路由下变量缺失。
 */
$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
if ($requestUri === '') {
    $requestUri = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
}
$isExtendPage = (strpos($requestUri, 'extending.php') !== false);

/**
 * neo 兼容层开关
 *
 * neo.css / neo-theme.js 是给「沿用 Typecho 原生后台 DOM 的扩展插件」用的
 * 兼容皮肤（.typecho-* / .btn / .primary / .neo-* 等类名）。它不是死代码，
 * 但只在扩展页加载，避免其全局规则污染 BooAdmin 的组件层。
 *
 * 站点可在 config.inc.php 中 define('BOOADMIN_COMPAT_NEO', true/false) 覆盖：
 *   true  —— 所有后台页都加载（仅当插件确实全局依赖原生类名时）
 *   false —— 完全禁用
 */
$booadminCompatNeo = defined('BOOADMIN_COMPAT_NEO')
    ? (bool) BOOADMIN_COMPAT_NEO
    : $isExtendPage;

/**
 * 幂等加载后台脚本。
 *
 * 多个片段（table-js.php / editor-js.php）可能都需要同一个库。用请求级去重
 * 取代「各自写一遍脚本标签」，避免同一页面重复加载与重复执行，
 * 也让新增片段时无需关心别的片段是否已加载过。
 *
 * @param string $file  admin/js/ 下的文件名
 * @param bool   $defer 是否延迟执行（等 DOM 解析完成）
 */
function booadminScriptOnce($file, $defer = false) {
    static $loaded = [];

    if (isset($loaded[$file])) {
        return;
    }
    $loaded[$file] = true;

    /**
     * adminStaticUrl() 自带 Typecho 核心版本号，再拼主题版本会产生
     * jquery.js?v=1.3.1?v=1.3.8.2 这样的双重查询串。
     * 这里直接取后台地址拼 js/ 目录，只加 BooAdmin 版本号。
     */
    $src = \Widget\Options::alloc()->adminUrl('js/' . $file, true);

    echo '<script' . ($defer ? ' defer' : '') . ' src="' .
        htmlspecialchars($src, ENT_QUOTES, 'UTF-8') .
        '?v=' . MOFLOW_ADMIN_VERSION . '"></script>' . "\n";
}

/**
 * 把任意 PHP 值安全地转成内联 <script> 中可直接使用的 JS 字面量。
 *
 * JSON_HEX_* 把 < > & ' " 全部转成 \uXXXX，使值不可能提前闭合脚本标签
 * 或逃逸出字符串/属性上下文；JSON_UNESCAPED_SLASHES 保留 URL 可读性。
 * 所有 PHP → JS 的注入点都应改用本函数，禁止裸 echo 或 addslashes。
 *
 * 用法（PHP 片段）：把 booadminJson($cfg) 的输出放进内联 script 的变量赋值即可。
 *
 * @param mixed $value 任意可 JSON 化的值
 * @return string JS 字面量（失败时返回 null 字面量）
 */
function booadminJson($value) {
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    $json = json_encode($value, $flags);

    // 非法 UTF-8 等导致编码失败时，降级为 null 而非产生语法错误
    return $json === false ? 'null' : $json;
}

/**
 * 与 booadminJson 配套：输出一个已转义、可直接放进 HTML 属性值的字符串。
 * 供 data-* 等属性使用，避免手写 htmlspecialchars 时漏掉 ENT_QUOTES。
 *
 * @param mixed $value
 * @return string
 */
function booadminAttr($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * 用户组在界面上的文案
 *
 * 库里存的是 administrator / editor / contributor / subscriber，
 * 这里翻成当前语言的说法；认不出的组名原样返回。
 *
 * @param string $group 组名
 * @return string
 */
function booadminGroupLabel($group) {
    $labels = [
        'administrator' => _t('管理员'),
        'editor' => _t('编辑'),
        'contributor' => _t('贡献者'),
        'subscriber' => _t('关注者'),
    ];
    $group = is_string($group) ? $group : strval($group);
    return $labels[$group] ?? $group;
}

/**
 * 统一的头像处理函数
 * @param string $mail 邮箱地址
 * @param string $name 用户名（用于降级头像）
 * @param int $size 头像大小
 * @param string $className 自定义CSS类
 * @return string 头像HTML
 */
function getAvatar($mail, $name, $size = 48, $className = '') {
    // 生成邮箱的MD5哈希，用于cookie键名
    $mailHash = md5(strtolower(trim($mail)));
    $cookieKey = 'avatar_failed_' . $mailHash;
    
    // 检查cookie是否记录了头像加载失败
    $avatarFailed = isset($_COOKIE[$cookieKey]) && $_COOKIE[$cookieKey] == 1;
    
    // 生成用户名首字母
    $firstChar = $name ? mb_substr($name, 0, 1, 'UTF-8') : '?';
    
    // 检查是否使用HTTPS；SERVER_PORT 在部分 CGI/FastCGI 环境下可能不存在
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    
    // 更加灵活的尺寸计算
    $baseSize = max(8, floor($size / 8));
    $sizeClass = 'w-' . $baseSize . ' h-' . $baseSize;
    
    // 根据尺寸设置合适的文本大小
    $textSizeMap = [
        4 => 'text-xs',
        5 => 'text-sm',
        6 => 'text-base',
        7 => 'text-lg',
        8 => 'text-xl',
        9 => 'text-2xl',
        10 => 'text-3xl',
        11 => 'text-4xl',
        12 => 'text-5xl'
    ];
    $textSize = $textSizeMap[$baseSize] ?? 'text-sm';
    
    // 过滤className参数，只允许有效的CSS类名字符
    $className = preg_replace('/[^a-zA-Z0-9\s\-]/', '', $className);
    
    // 如果头像加载失败过，直接返回降级头像
    if ($avatarFailed) {
        return '<div class="' . $className . ' ' . $sizeClass . ' flex items-center justify-center bg-gradient-to-br from-blue-500 to-blue-600 text-white font-bold ' . $textSize . ' border border-gray-200">' . htmlspecialchars($firstChar, ENT_QUOTES, 'UTF-8') . '</div>';
    }
    
    // 生成Gravatar URL
    $gravatarUrl = \Typecho\Common::gravatarUrl($mail, $size, 'X', 'mm', $isSecure);
    
    // 生成头像 HTML。
    // 历史上用内联 onerror 属性拼接 JS + document.cookie，属于内联脚本注入面；
    // 现改为 data-* 属性，由 common-js.php 里的事件委托统一处理加载失败，
    // 页面上不再出现任何内联事件处理器。所有属性均经 htmlspecialchars。
    $cookieKeyAttr = htmlspecialchars($cookieKey, ENT_QUOTES, 'UTF-8');
    $cookieExpire = 30 * 24 * 60 * 60; // 30天
    $gravatarAttr = htmlspecialchars($gravatarUrl, ENT_QUOTES, 'UTF-8');
    $nameAttr = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $charHtml = htmlspecialchars($firstChar, ENT_QUOTES, 'UTF-8');

    $html = '<div class="relative ' . $className . ' ' . $sizeClass . ' flex-shrink-0">';
    $html .= '<img src="' . $gravatarAttr . '" alt="' . $nameAttr . '" class="w-full h-full object-cover border border-gray-200 booadmin-avatar-image"'
        . ' data-avatar-fail-key="' . $cookieKeyAttr . '"'
        . ' data-avatar-fail-age="' . (int) $cookieExpire . '" />';
    $html .= '<div class="booadmin-avatar-fallback w-full h-full items-center justify-center bg-gradient-to-br from-blue-500 to-blue-600 text-white font-bold ' . $textSize . ' border border-gray-200 absolute inset-0">' . $charHtml . '</div>';
    $html .= '</div>';

    return $html;
}

/** 检测是否是第一次登录 */
$currentMenu = $menu->getCurrentMenu();

if (!empty($currentMenu)) {
    $params = parse_url($currentMenu[2]);
    $adminFile = basename($params['path']);

    if (!$user->logged && !\Typecho\Cookie::get('__typecho_first_run')) {
        if ('welcome.php' != $adminFile) {
            $response->redirect(\Typecho\Common::url('welcome.php', $options->adminUrl));
        } else {
            \Typecho\Cookie::set('__typecho_first_run', 1);
        }
    } elseif ($user->pass('administrator', true)) {
        /** 检测版本是否升级 */
        $mustUpgrade = version_compare(\Typecho\Common::VERSION, $options->version, '>');

        if ($mustUpgrade && 'upgrade.php' != $adminFile && 'backup.php' != $adminFile) {
            $response->redirect(\Typecho\Common::url('upgrade.php', $options->adminUrl));
        } elseif (!$mustUpgrade && 'upgrade.php' == $adminFile) {
            $response->redirect($options->adminUrl);
        } elseif (!$mustUpgrade && 'welcome.php' == $adminFile && $user->logged) {
            $response->redirect($options->adminUrl);
        }
    }
}
