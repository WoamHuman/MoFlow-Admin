<?php
include 'common.php';

if ($user->hasLogin()) {
    $response->redirect($options->adminUrl);
}
$rememberName = htmlspecialchars(\Typecho\Cookie::get('__typecho_remember_name', ''));
\Typecho\Cookie::delete('__typecho_remember_name');

$bodyClass = 'body-100';

// 检测 Passkey 插件是否已安装激活
$activates = \Typecho\Plugin::export();
$hasPasskey = isset($activates['activated']) && in_array('Passkey', array_keys($activates['activated']));

// 缓存破坏用插件资源自身的文件时间：原来用 floor(time()/60)，等于每分钟换一个地址，
// 静态资源永远不缓存（也会打穿 CDN）。取不到文件时退回版本号。
$passkeyCss = __DIR__ . '/../usr/plugins/Passkey/assist/css/style.css';
$passkeyJs = __DIR__ . '/../usr/plugins/Passkey/assist/js/passkey.js';
$cacheTs = max((int) @filemtime($passkeyCss), (int) @filemtime($passkeyJs), 0) ?: MOFLOW_ADMIN_VERSION;

include 'header.php';
?>
<?php
$markChar = htmlspecialchars(mb_substr(trim($options->title) ?: 'Typecho', 0, 1, 'UTF-8'), ENT_QUOTES, 'UTF-8');
$hasDescription = trim((string) $options->description) !== '';
?>
<div class="moflow-login min-h-screen flex bg-discord-light text-discord-text">
    <!-- 左：品牌栏。站名放大成一句标题、描述降一级，整栏左对齐，
         靠字号与留白撑场面；不铺插画、不加线条（皮肤 27 节） -->
    <div class="login-hero hidden md:flex md:w-1/2 flex-col justify-center relative">
        <div class="login-hero-text relative z-10">
            <p class="login-kicker"><?php _e('控制台'); ?></p>
            <h1 data-mark="<?php echo $markChar; ?>"><span class="login-title-text"><?php $options->title(); ?></span></h1>
            <?php if ($hasDescription): ?>
            <p class="login-desc"><?php $options->description(); ?></p>
            <?php endif; ?>
        </div>
        <div class="login-hero-copy absolute text-xs">
            <span>Typecho <?php echo htmlspecialchars($options->version, ENT_QUOTES, 'UTF-8'); ?></span>
            <span>MoFlow <?php echo htmlspecialchars(MOFLOW_ADMIN_VERSION, ENT_QUOTES, 'UTF-8'); ?></span>
            <span>Copyright &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars(MOFLOW_ADMIN_BRAND, ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    </div>

    <!-- 右：登录表单 -->
    <div class="login-panel w-full md:w-1/2 flex items-center justify-center p-8 sm:p-12 lg:p-16 overflow-y-auto">
        <div class="login-form">
            <!-- 手机上没有左栏，品牌标识挪到表单顶部 -->
            <div class="login-brand">
                <span class="login-mark"><?php echo $markChar; ?></span>
                <span class="login-brand-name"><?php $options->title(); ?></span>
            </div>

            <h2><?php _e('欢迎回来'); ?></h2>
            <p class="login-sub"><?php _e('请登录您的账号以继续'); ?></p>

            <form action="<?php $options->loginAction(); ?>" method="post" name="login" role="form">
                <div class="login-field">
                    <label for="name"><?php _e('用户名'); ?></label>
                    <input type="text" id="name" name="name" value="<?php echo $rememberName; ?>" required autofocus autocomplete="username" placeholder="<?php _e('请输入用户名或邮箱'); ?>" />
                </div>

                <div class="login-field">
                    <div class="login-field-head">
                        <label for="password"><?php _e('密码'); ?></label>
                        <?php
                        if (isset($activates['activated']) && in_array('Passport', array_keys($activates['activated']))) {
                            echo '<a href="' . \Typecho\Common::url('passport/forgot', $options->index) . '">' . _t('忘记密码？') . '</a>';
                        }
                        ?>
                    </div>
                    <input type="password" id="password" name="password" required autocomplete="current-password" placeholder="<?php _e('请输入密码'); ?>" />
                </div>

                <div class="login-remember">
                    <input id="remember" name="remember" type="checkbox" value="1" class="h-4 w-4 text-discord-accent focus:ring-discord-accent border-gray-300">
                    <label for="remember"><?php _e('下次自动登录'); ?></label>
                </div>

                <button type="submit" class="login-submit"><?php _e('登 录'); ?></button>
                <input type="hidden" name="referer" value="<?php echo $request->filter('html')->get('referer'); ?>" />
            </form>

            <!-- Passkey 登录区域 -->
            <?php if ($hasPasskey): ?>
            <link rel="stylesheet" href="<?php echo \Typecho\Common::url('usr/plugins/Passkey/assist/css/style.css?t=' . $cacheTs, $options->rootUrl); ?>">
            <script>var PASSKEY_ACTION_URL = <?php echo booadminJson(\Typecho\Common::url('action/passkey', $options->index)); ?>;</script>
            <script src="<?php echo \Typecho\Common::url('usr/plugins/Passkey/assist/js/passkey.js?t=' . $cacheTs, $options->rootUrl); ?>"></script>
            <div id="passkey-login-container" class="login-passkey">
                <button type="button" id="passkey-login-btn" class="login-submit">
                    <span id="passkey-btn-text"><?php _e('使用 Passkey 登录'); ?></span>
                </button>
            </div>
            <script>
            document.addEventListener('DOMContentLoaded', function () {
                var btn = document.getElementById('passkey-login-btn');
                var btnText = document.getElementById('passkey-btn-text');
                if (!btn) return;

                btn.addEventListener('click', function () {
                    if (btn.disabled) return;
                    btn.disabled = true;
                    btn.classList.add('opacity-60', 'cursor-not-allowed');
                    btnText.textContent = <?php echo booadminJson(_t('正在验证...')); ?>;

                    PasskeyManager.login()
                        .catch(function (err) {
                            console.error('Passkey login failed:', err);
                        })
                        .finally(function () {
                            btn.disabled = false;
                            btn.classList.remove('opacity-60', 'cursor-not-allowed');
                            btnText.textContent = <?php echo booadminJson(_t('使用 Passkey 登录')); ?>;
                        });
                });
            });
            </script>
            <?php endif; ?>

            <?php if ($options->allowRegister): ?>
            <p class="login-alt">
                <?php _e('没有账号？'); ?>
                <a href="<?php $options->registerUrl(); ?>"><?php _e('创建一个账号'); ?></a>
            </p>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php 
include 'common-js.php';
?>
<script>
$(document).ready(function () {
    $('#name').focus();
});
/**
 * Passkey 按钮的颜色与尺寸交给皮肤（.login-form #passkey-login-btn）：
 * 它是次要入口，用描边按钮，不再由脚本强行盖成强调色 ——
 * 两个通栏的朱砂按钮叠在一起太重，也和「克制」相反。
 */
</script>
<?php
include 'footer.php';
?>