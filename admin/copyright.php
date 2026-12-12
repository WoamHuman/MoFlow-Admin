<?php if(!defined('__TYPECHO_ADMIN__')) exit; ?>
<?php
/* 品牌与仓库地址定义在 common.php 的 MOFLOW_ADMIN_BRAND / MOFLOW_ADMIN_REPO */
$moflowAdminBrand = MOFLOW_ADMIN_BRAND;
$moflowAdminRepo  = MOFLOW_ADMIN_REPO;
?>

<div class="booadmin-copyright-overlay" id="booadminCopyrightOverlay"></div>

<footer id="admin-footer" class="flex-shrink-0 py-4 text-center text-xs text-discord-muted bg-gray-50 border-t border-gray-200" role="contentinfo">
    <div class="mb-2">
        <span><a href="https://typecho.org" class="font-medium hover:text-discord-accent transition-colors" target="_blank" rel="noopener noreferrer">Typecho</a></span>
        <span class="mx-2 text-gray-300">&bull;</span>
        <span><?php _e('由 <a href="https://typecho.org" class="hover:text-discord-accent" target="_blank" rel="noopener">%s</a> 驱动, 版本 %s', $options->software, $options->version); ?></span>
        <span class="mx-2 text-gray-300">&bull;</span>
        <span>Theme by <span class="booadmin-copyright-tooltip">
            <a href="<?php echo htmlspecialchars($moflowAdminRepo, ENT_QUOTES, 'UTF-8'); ?>" class="font-medium hover:text-discord-accent transition-colors" target="_blank" rel="noopener" aria-haspopup="dialog" aria-controls="booadminCopyrightPopup" aria-expanded="false"><?php echo htmlspecialchars($moflowAdminBrand, ENT_QUOTES, 'UTF-8'); ?></a>
        </span></span>
    </div>

    <!-- 版权弹层是 position:fixed 居中的，跟触发它的 .booadmin-copyright-tooltip 没有定位关系，
         所以必须是页脚的直接子节点 —— 原来把它塞在 <span> 里（span 套 div 是无效嵌套，
         全靠浏览器容错，而且 a11y 树里那个 span 会被当成一段普通行内文本）。 -->
    <div class="booadmin-copyright-popup" id="booadminCopyrightPopup" role="dialog" aria-modal="true" aria-labelledby="booadminCopyrightTitle" aria-hidden="true">
        <button type="button" class="close-btn" id="booadminCopyrightClose" aria-label="<?php _e('关闭'); ?>">&times;</button>
        <h3 id="booadminCopyrightTitle"><?php _e('关于 MoFlow 后台'); ?></h3>
        <div class="version"><?php _e('版本'); ?> <?php echo MOFLOW_ADMIN_VERSION; ?> <span class="upstream">(BooAdmin <?php echo BOOADMIN_VERSION; ?>)</span></div>
        <div class="content">
            <div class="left">
                <p class="main-copy"><strong><?php _e('MoFlow 后台基于 BooAdmin 1.3.8 改写。'); ?></strong><?php _e('配色与间距按前台同一套纸墨体系重做，移动端布局、编辑器交互与列表页组件全部重排，原版层层叠加的样式覆盖也做了收敛。发现问题请在仓库提 issue。'); ?></p>
                <ul class="support-points">
                    <li><strong><?php _e('视觉：'); ?></strong><?php _e('朱砂强调色只留给可点击与当前位置，中性色承担信息层级。'); ?></li>
                    <li><strong><?php _e('移动端：'); ?></strong><?php _e('侧栏抽屉、编辑页工具条、列表页卡片分别重排，按 390px 视口校准。'); ?></li>
                    <li><strong><?php _e('编辑器：'); ?></strong><?php _e('吸顶操作条、正文随内容增高、抓手拖拽、专注全屏。'); ?></li>
                </ul>
                <div class="action">
                    <a href="<?php echo htmlspecialchars($moflowAdminRepo, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php _e('访问 GitHub 仓库'); ?></a>
                    <a href="https://typecho.org" class="secondary" target="_blank" rel="noopener"><?php _e('Typecho 官网'); ?></a>
                </div>
            </div>
        </div>
    </div>
    <nav class="space-x-3 text-gray-400">
        <a href="https://docs.typecho.org" class="hover:text-discord-accent transition-colors" target="_blank" rel="noopener"><?php _e('帮助文档'); ?></a>
        <span>|</span>
        <a href="https://forum.typecho.org" class="hover:text-discord-accent transition-colors" target="_blank" rel="noopener"><?php _e('支持论坛'); ?></a>
        <span>|</span>
        <a href="https://github.com/typecho/typecho/issues" class="hover:text-discord-accent transition-colors" target="_blank" rel="noopener"><?php _e('报告错误'); ?></a>
        <span>|</span>
        <a href="https://typecho.org/download" class="hover:text-discord-accent transition-colors" target="_blank" rel="noopener"><?php _e('资源下载'); ?></a>
    </nav>
</footer>

<script>
    /* 版权弹层：定位、开合、焦点都自己管。
       没有复用 BooAdmin.ui.Modal —— 那个是 confirm/alert 的标题+正文+两按钮骨架，
       塞不进这里的双栏内容（说明文字 + 二维码图 + 两个跳转），硬套只会多一层 DOM。 */
    (function () {
        var popup = document.getElementById('booadminCopyrightPopup');
        var overlay = document.getElementById('booadminCopyrightOverlay');
        var trigger = document.querySelector('.booadmin-copyright-tooltip a');
        var closeBtn = document.getElementById('booadminCopyrightClose');
        if (!popup || !overlay || !trigger) return;

        var lastFocus = null;
        var FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

        function open() {
            if (popup.classList.contains('show')) return;
            lastFocus = document.activeElement;
            popup.classList.add('show');
            overlay.classList.add('show');
            popup.setAttribute('aria-hidden', 'false');
            trigger.setAttribute('aria-expanded', 'true');
            if (closeBtn) closeBtn.focus();
        }

        function close() {
            if (!popup.classList.contains('show')) return;
            popup.classList.remove('show');
            overlay.classList.remove('show');
            popup.setAttribute('aria-hidden', 'true');
            trigger.setAttribute('aria-expanded', 'false');
            /* 关掉后把焦点还回触发链接（dialog 的通用约定），
               而不是打开前的 activeElement —— 鼠标打开时那通常是 body。 */
            if (trigger && typeof trigger.focus === 'function') {
                trigger.focus();
            }
            lastFocus = null;
        }

        trigger.addEventListener('click', function (e) {
            e.preventDefault();
            open();
        });
        if (closeBtn) closeBtn.addEventListener('click', close);
        overlay.addEventListener('click', close);

        document.addEventListener('keydown', function (e) {
            if (!popup.classList.contains('show')) return;
            if (e.key === 'Escape') {
                e.preventDefault();
                close();
                return;
            }
            if (e.key !== 'Tab') return;
            /* 焦点圈在弹窗里：底下整页还铺着遮罩，Tab 跑到遮罩后的页脚链接上等于摸黑操作 */
            var items = popup.querySelectorAll(FOCUSABLE);
            if (!items.length) return;
            var first = items[0];
            var last = items[items.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        });
    })();
</script>
