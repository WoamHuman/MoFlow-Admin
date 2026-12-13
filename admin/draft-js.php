<?php if (!defined('__TYPECHO_ADMIN__')) exit; ?>
<?php
/**
 * 撰写页本地草稿（localStorage）
 *
 * 定位：服务端保存失败的兜底，不是自动保存的替代品。
 *   - 按 cid 分键（新文章用独立的 new 键），只存标题与正文；
 *   - 只在「内容确实变了」时写，且写入做 1.2s 防抖，不逐键写存储；
 *   - 加载时与服务端内容比对，只有本地比服务端新才提示，恢复 / 忽略都必须用户点；
 *   - 服务端保存成功（AJAX）后立刻清理；手动提交跳转的情况靠 sessionStorage
 *     记一个提交快照，落地页比对一致即视作已保存。
 *
 * 与 write-js.php 的分工：那边管保存请求与状态文案，这边只管本地副本与恢复提示。
 */
$moflowDraftConfig = [
    'cid'      => (int) ($post->cid ?? 0),
    // 服务端最后修改时间（毫秒），用于判断本地副本是否更新；新文章为 0
    'modified' => (int) ($post->modified ?? 0) * 1000,
];
?>
<script>
(function () {
    'use strict';

    var CFG = <?php echo booadminJson($moflowDraftConfig); ?>;
    var PREFIX = 'moflow_draft_v1:';
    var SUBMIT_MARK = 'moflow_draft_submitted';
    var DEBOUNCE = 1200;

    function ready(fn) {
        if (document.readyState !== 'loading') {
            fn();
        } else {
            document.addEventListener('DOMContentLoaded', fn);
        }
    }

    ready(function () {
        var form = document.querySelector('form[name=write_post]');
        var title = document.getElementById('title');
        var text = document.getElementById('text');

        if (!form || !text) {
            return;
        }

        var $form = window.jQuery ? window.jQuery(form) : null;
        var hint = document.getElementById('moflow-draft-hint');
        var notice = document.getElementById('moflow-draft-notice');
        var noticeText = notice ? notice.querySelector('.moflow-draft-notice-text') : null;
        var restoreBtn = notice ? notice.querySelector('.moflow-draft-restore') : null;
        var discardBtn = notice ? notice.querySelector('.moflow-draft-discard') : null;

        var key = PREFIX + (CFG.cid > 0 ? CFG.cid : 'new');
        var base = {t: title ? title.value : '', c: text.value};
        var lastWritten = null;
        var writeTimer = null;
        var pendingDraft = null;

        // ---------------------------------------------------------------
        // 存储读写：隐私模式 / 配额满都不应打断写文章
        // ---------------------------------------------------------------
        function read(key) {
            try {
                var raw = window.localStorage.getItem(key);

                if (!raw) {
                    return null;
                }

                var data = JSON.parse(raw);

                if (!data || typeof data.t !== 'string' || typeof data.c !== 'string') {
                    return null;
                }

                return data;
            } catch (e) {
                return null;
            }
        }

        function write(key, data) {
            try {
                window.localStorage.setItem(key, JSON.stringify(data));
                return true;
            } catch (e) {
                return false;
            }
        }

        function remove(key) {
            try {
                window.localStorage.removeItem(key);
            } catch (e) {
                // 忽略
            }
        }

        function pad(n) {
            return (n < 10 ? '0' : '') + n;
        }

        function formatTime(ms) {
            var d = new Date(ms);

            if (isNaN(d.getTime())) {
                return '';
            }

            var now = new Date(),
                sameDay = d.getFullYear() === now.getFullYear()
                    && d.getMonth() === now.getMonth()
                    && d.getDate() === now.getDate();

            return (sameDay ? '' : pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + ' ')
                + pad(d.getHours()) + ':' + pad(d.getMinutes());
        }

        function currentPayload() {
            return {t: title ? title.value : '', c: text.value};
        }

        function isSameContent(a, b) {
            return !!a && !!b && a.t === b.t && a.c === b.c;
        }

        function setHint(ms) {
            if (!hint) {
                return;
            }

            if (!ms) {
                hint.hidden = true;
                hint.textContent = '';
                return;
            }

            hint.hidden = false;
            hint.textContent = '<?php _e('本地草稿'); ?> · ' + formatTime(ms);
        }

        // ---------------------------------------------------------------
        // 写入：防抖 + 内容比对，回到与服务端一致时直接清掉副本
        // ---------------------------------------------------------------
        function flush() {
            if (writeTimer) {
                clearTimeout(writeTimer);
                writeTimer = null;
            }

            var payload = currentPayload();

            if (isSameContent(payload, base)) {
                remove(key);
                lastWritten = null;
                setHint(0);
                return;
            }

            if (!payload.t && !payload.c) {
                remove(key);
                lastWritten = null;
                setHint(0);
                return;
            }

            if (isSameContent(payload, lastWritten)) {
                return;
            }

            var stored = {t: payload.t, c: payload.c, at: Date.now()};

            if (write(key, stored)) {
                lastWritten = stored;
                setHint(stored.at);
            }
        }

        function schedule() {
            if (writeTimer) {
                clearTimeout(writeTimer);
            }

            writeTimer = setTimeout(flush, DEBOUNCE);
        }

        // ---------------------------------------------------------------
        // 手动提交后跳转的落地页：与提交快照一致的副本说明服务端已收到
        // 「新文章」保存后会换成带 cid 的地址，所以 new 键也要一起比
        // ---------------------------------------------------------------
        function clearSubmittedCopy() {
            var mark = null;

            try {
                mark = JSON.parse(window.sessionStorage.getItem(SUBMIT_MARK) || 'null');
            } catch (e) {
                mark = null;
            }

            if (!mark) {
                return;
            }

            var candidates = [PREFIX + 'new', PREFIX + CFG.cid];

            for (var i = 0; i < candidates.length; i ++) {
                var copy = read(candidates[i]);

                if (isSameContent(copy, mark)) {
                    remove(candidates[i]);
                }
            }

            try {
                window.sessionStorage.removeItem(SUBMIT_MARK);
            } catch (e) {
                // 忽略
            }
        }

        // ---------------------------------------------------------------
        // 加载时的三方比对：本地副本 / 服务端内容 / 本次编辑
        // ---------------------------------------------------------------
        function reconcile() {
            var saved = read(key);

            if (!saved) {
                return;
            }

            // 与服务端内容一致：说明这份副本已经保存过了，静默清掉
            if (isSameContent(saved, base)) {
                remove(key);
                return;
            }

            // 服务端在本地副本之后又保存过：服务端更新，以服务端为准
            if (CFG.modified > 0 && saved.at <= CFG.modified) {
                remove(key);
                return;
            }

            pendingDraft = saved;

            if (!notice || !noticeText) {
                return;
            }

            noticeText.textContent = (CFG.cid > 0
                ? '<?php _e('发现一份未保存到服务端的本地草稿'); ?>'
                : '<?php _e('发现一份未保存的本地草稿'); ?>')
                + ' · ' + formatTime(saved.at)
                + ' · <?php _e('本地副本比当前内容新'); ?>';
            notice.hidden = false;
        }

        function applyDraft(draft) {
            if (title) {
                title.value = draft.t;
                title.dispatchEvent(new Event('input', {bubbles: true}));
            }

            text.value = draft.c;
            text.dispatchEvent(new Event('input', {bubbles: true}));

            if ($form) {
                $form.trigger('write');
            }

            lastWritten = {t: draft.t, c: draft.c, at: draft.at};
            setHint(draft.at);
        }

        // ---------------------------------------------------------------
        // 用户操作：恢复 / 忽略（都不自动覆盖）
        // ---------------------------------------------------------------
        if (restoreBtn) {
            restoreBtn.addEventListener('click', function () {
                if (!pendingDraft) {
                    return;
                }

                applyDraft(pendingDraft);
                pendingDraft = null;

                if (notice) {
                    notice.hidden = true;
                }

                text.focus();

                if (window.TypechoNotification) {
                    TypechoNotification.success('<?php _e('已恢复本地草稿'); ?>');
                }
            });
        }

        if (discardBtn) {
            discardBtn.addEventListener('click', function () {
                pendingDraft = null;
                remove(key);
                lastWritten = null;
                setHint(0);

                if (notice) {
                    notice.hidden = true;
                }

                if (window.TypechoNotification) {
                    TypechoNotification.notice('<?php _e('已忽略本地草稿'); ?>');
                }
            });
        }

        // ---------------------------------------------------------------
        // 事件接线
        // ---------------------------------------------------------------
        if (title) {
            title.addEventListener('input', schedule);
        }

        text.addEventListener('input', schedule);

        // 服务端保存成功：副本已被服务端接管，清掉并更新状态位
        if ($form) {
            $form.on('moflow:saved', function (e, o) {
                remove(PREFIX + 'new');
                remove(PREFIX + (o && o.cid ? o.cid : ''));
                remove(key);
                lastWritten = null;
                setHint(0);

                if (notice) {
                    notice.hidden = true;
                }

                // 新文章拿到 cid 之后，后续编辑按新 cid 分键
                if (o && o.cid && String(o.cid) !== String(CFG.cid)) {
                    CFG.cid = parseInt(o.cid, 10) || 0;
                    base = currentPayload();
                    key = PREFIX + CFG.cid;
                }
            });

            $form.on('moflow:savefailed', function () {
                // 保存失败时把当前内容立刻落到本地，别等防抖
                flush();
            });

            $form.on('moflow:submitting', function () {
                flush();

                try {
                    var payload = currentPayload();
                    window.sessionStorage.setItem(SUBMIT_MARK, JSON.stringify({
                        t: payload.t,
                        c: payload.c,
                        at: Date.now()
                    }));
                } catch (e) {
                    // 忽略
                }
            });
        }

        // 关页 / 切后台：把防抖中的改动立刻落盘
        window.addEventListener('pagehide', flush);
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') {
                flush();
            }
        });

        clearSubmittedCopy();
        reconcile();
    });
})();
</script>
