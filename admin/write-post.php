<?php
include 'common.php';
include 'header.php';
include 'menu.php';

$post = \Widget\Contents\Post\Edit::alloc()->prepare();
?>
<main class="write-screen flex-1 flex flex-col overflow-hidden bg-discord-light">
    <!-- Top Header -->
    <header class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6 z-10">
        <div class="flex items-center text-discord-muted">
            <button id="mobile-menu-btn" class="mr-4 md:hidden text-discord-text focus:outline-none">
                <i class="fas fa-bars"></i>
            </button>
            <i class="fas fa-edit mr-2 hidden md:inline"></i>
            <span class="mx-2 hidden md:inline">/</span>
            <span class="font-medium text-discord-text"><?php _e('撰写文章'); ?></span>
        </div>
        <div class="flex items-center space-x-4">
            <a href="<?php $options->siteUrl(); ?>" class="text-discord-muted hover:text-discord-accent transition-colors" title="<?php _e('查看网站'); ?>" target="_blank">
                <i class="fas fa-globe"></i>
            </a>
            <a href="<?php $options->adminUrl('profile.php'); ?>" class="text-discord-muted hover:text-discord-accent transition-colors" title="<?php _e('个人资料'); ?>">
                <i class="fas fa-user-circle"></i>
            </a>
        </div>
    </header>

    <!-- Content Area -->
    <div class="flex-1 min-w-0 overflow-x-hidden overflow-y-auto p-4 md:p-8">
        <div class="w-full max-w-none min-w-0 mx-auto h-full flex flex-col">
             <form class="flex flex-col lg:flex-row gap-6 flex-1 min-h-0 min-w-0" action="<?php $security->index('/action/contents-post-edit'); ?>" method="post" name="write_post">
                <!-- Main Editor Area -->
                <div class="flex-1 min-w-0 flex flex-col min-h-0 overflow-y-auto lg:overflow-visible">
                    <!--
                      常驻操作条：原本「发布 / 保存草稿 / 预览」在正文下方，写长文要一路滚到底
                      才能提交。这里在顶部放一份 sticky 副本，用 data-moflow-proxy 代理点击
                      底部原按钮 —— 不重排表单字段顺序，也就不会碰到同名 do 参数的覆盖问题。
                    -->
                    <?php
                    // 初始保存状态：已有文章用服务端的最后修改时间，
                    // 新文章没有服务端版本，只说「未保存」。后续由 write-js.php 接管。
                    $moflowSavedText = _t('未保存');
                    if ($post->have()) {
                        $moflowSavedText = _t('已保存');
                        if ($post->modified > 0) {
                            $moflowSavedText .= ' · ' . (new \Typecho\Date($post->modified))->format('H:i');
                        }
                    }
                    ?>
                    <div class="moflow-write-bar">
                        <div class="moflow-write-meta">
                            <span class="moflow-write-words">0 <?php _e('字'); ?></span>
                            <span class="moflow-write-status" id="moflow-save-status" data-state="<?php echo $post->have() ? 'saved' : 'dirty'; ?>" aria-live="polite"><?php echo htmlspecialchars($moflowSavedText); ?></span>
                            <span class="moflow-write-local" id="moflow-draft-hint" hidden></span>
                        </div>
                        <div class="moflow-write-actions">
                            <button type="button" data-moflow-proxy="btn-preview" class="px-3 py-1.5 bg-white border border-gray-300 text-discord-text hover:bg-gray-50 transition-colors text-sm font-medium">
                                <i class="far fa-eye mr-1"></i> <?php _e('预览'); ?>
                            </button>
                            <button type="button" data-moflow-proxy="btn-save" class="px-3 py-1.5 bg-white border border-gray-300 text-discord-text hover:bg-gray-50 transition-colors text-sm font-medium">
                                <i class="far fa-save mr-1"></i> <?php _e('保存草稿'); ?>
                            </button>
                            <button type="button" data-moflow-proxy="btn-submit" class="px-4 py-1.5 bg-discord-accent text-white font-medium hover:bg-blue-600 transition-colors text-sm">
                                <i class="fas fa-paper-plane mr-1"></i> <?php _e('发布文章'); ?>
                            </button>
                        </div>
                    </div>
                    <?php
                    // 本地草稿提示条：默认隐藏，由 admin/draft-js.php 在发现「本地比服务端新」时填入并显示。
                    // 恢复 / 忽略都得用户点，绝不自动覆盖正文。
                    ?>
                    <div class="moflow-draft-notice" id="moflow-draft-notice" role="status" hidden>
                        <i class="far fa-clock" aria-hidden="true"></i>
                        <span class="moflow-draft-notice-text"></span>
                        <span class="moflow-draft-notice-actions">
                            <button type="button" class="moflow-draft-restore"><?php _e('恢复草稿'); ?></button>
                            <button type="button" class="moflow-draft-discard"><?php _e('忽略'); ?></button>
                        </span>
                    </div>
                    <script>
                    // 注意：这段脚本位于 textarea 之前，必须等 DOM 就绪再取元素，
                    // 否则 document.getElementById('text') 为 null，字数与快捷键会静默失效。
                    document.addEventListener('DOMContentLoaded', function () {
                        // 顶部操作条：代理点击底部原按钮
                        var proxies = document.querySelectorAll('[data-moflow-proxy]');
                        Array.prototype.forEach.call(proxies, function (btn) {
                            btn.addEventListener('click', function () {
                                var target = document.getElementById(btn.getAttribute('data-moflow-proxy'));
                                if (target) target.click();
                            });
                        });

                        // 字数统计。保存状态（未保存 / 正在保存 / 已保存 / 失败）统一由
                        // write-js.php 的 setSaveState 输出，这里不再重复写，避免两处抢同一个节点。
                        var ta = document.getElementById('text');
                        var title = document.getElementById('title');
                        var words = document.querySelector('.moflow-write-words');
                        if (!ta || !words) return;

                        var WORD_UNIT = ' <?php _e('字'); ?>';
                        function countWords() {
                            // 中文按字计，忽略空白
                            return ta.value.replace(/\s+/g, '').length;
                        }
                        function renderWords() {
                            words.textContent = countWords() + WORD_UNIT;
                        }

                        renderWords();
                        ta.addEventListener('input', renderWords);
                        // 改标题同样算「有未保存更改」：把写入事件升格成表单的 write，
                        // write-js 才会标记 changed、自动保存（若开启）与离开提醒。
                        if (title) {
                            title.addEventListener('input', function () {
                                if (ta.form) {
                                    try {
                                        ta.form.dispatchEvent(new Event('write', { bubbles: true }));
                                    } catch (err) {}
                                }
                            });
                        }

                        // Ctrl/Cmd + S 保存草稿
                        document.addEventListener('keydown', function (e) {
                            if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) {
                                e.preventDefault();
                                var saveBtn = document.getElementById('btn-save');
                                if (saveBtn) saveBtn.click();
                            }
                        });
                    });
                    </script>
                    <?php if ($post->draft): ?>
                        <div class="mb-4 bg-yellow-50 border border-yellow-200 text-yellow-800 px-4 py-3 text-sm">
                            <?php if ($post->draft['cid'] != $post->cid): ?>
                                <?php $postModifyDate = new \Typecho\Date($post->draft['modified']); ?>
                                <cite><?php _e('你正在编辑的是保存于 %s 的修订版, 你也可以 <a href="%s" class="underline">删除它</a>', $postModifyDate->word(),
                                        $security->getIndex('/action/contents-post-edit?do=deleteDraft&cid=' . $post->cid)); ?></cite>
                            <?php else: ?>
                                <cite><?php _e('当前正在编辑的是未发布的草稿'); ?></cite>
                            <?php endif; ?>
                            <input name="draft" type="hidden" value="<?php echo $post->draft['cid'] ?>"/>
                        </div>
                    <?php endif; ?>

                    <div class="moflow-editor-shell bg-white border border-gray-100 p-6 mb-6 min-w-0 overflow-x-hidden">
                        <label for="title" class="sr-only"><?php _e('标题'); ?></label>
                        <input type="text" id="title" name="title" autocomplete="off" value="<?php $post->title(); ?>"
                               placeholder="<?php _e('在此输入标题'); ?>" class="w-full text-2xl font-bold border-none focus:outline-none focus:ring-0 placeholder-gray-300 text-discord-text mb-4 p-0"/>
                        
                        <!-- Permalink -->
                        <?php $permalink = \Typecho\Common::url($options->routingTable['post']['url'], $options->index);
                        [$scheme, $permalink] = explode(':', $permalink, 2);
                        $permalink = ltrim($permalink, '/');
                        $permalink = preg_replace("/\[([_a-z0-9-]+)[^\]]*\]/i", "{\\1}", $permalink);
                        if ($post->have()) {
                            $permalink = preg_replace_callback(
                                "/\{(cid|category|year|month|day)\}/i",
                                function ($matches) use ($post) {
                                    $key = $matches[1];
                                    return $post->getRouterParam($key);
                                },
                                $permalink
                            );
                        }
                        $input = '<input type="text" id="slug" name="slug" autocomplete="off" value="' . htmlspecialchars($post->slug ?? '') . '" class="mono border-b border-gray-300 focus:border-discord-accent focus:outline-none px-2 py-2 text-sm" style="min-height: 28px;" />';
                        /* 单行显示：{slug} 之前的前缀可省略号收缩，输入框与后缀固定不缩。
                           手机上原先整行折成两行（"http://" 独占一行），长文里很占地方。 */
                        $parts = preg_split('/\{slug\}/i', $permalink, 2);
                        $permalinkPrefix = $scheme . '://' . ($parts[0] ?? '');
                        $permalinkSuffix = $parts[1] ?? '';
                        $permalinkFull = $permalinkPrefix . ($post->have() ? strval($post->slug) : '') . $permalinkSuffix;
                        ?>
                        <p class="moflow-permalink text-sm text-discord-muted mb-4 font-mono">
                             <i class="fas fa-link mr-2 text-gray-400"></i>
                             <span class="permalink-line">
                               <span class="permalink-prefix" title="<?php echo htmlspecialchars($permalinkFull, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($permalinkPrefix, ENT_QUOTES, 'UTF-8'); ?></span>
                               <?php echo $input; ?><span class="permalink-suffix"><?php echo htmlspecialchars($permalinkSuffix, ENT_QUOTES, 'UTF-8'); ?></span>
                             </span>
                        </p>
                        <script>
                        /* 点前缀展开/收起：默认单行省略，展开后允许折行完整看路径 */
                        (function () {
                            var p = document.querySelector('.moflow-permalink');
                            if (!p) return;
                            var pre = p.querySelector('.permalink-prefix');
                            if (!pre) return;
                            pre.addEventListener('click', function () {
                                p.classList.toggle('is-expanded');
                            });
                        })();
                        </script>

                        <!-- Editor -->
                        <div class="editor-container pt-4">
                             <label for="text" class="sr-only"><?php _e('文章内容'); ?></label>
                            <textarea style="height: <?php $options->editorSize(); ?>px" autocomplete="off" id="text"
                                      name="text" class="w-full mono border-none focus:outline-none focus:ring-0 resize-none text-discord-text bg-transparent" placeholder="<?php _e('开始撰写...'); ?>"><?php echo htmlspecialchars($post->text); ?></textarea>
                        </div>
                        <!-- 自定义字段已移到右侧栏（排「高级选项」之后，默认折叠） -->
                    </div>
                    
                    <!-- 原按钮与隐藏字段仍保留在表单内供顶部操作条代理和保存脚本使用，但不再重复显示。 -->
                    <div class="moflow-write-source-actions" hidden>
                        <div class="moflow-write-footer flex items-center space-x-3 ml-auto">
                             <input type="hidden" name="do" value="publish" />
                            <input type="hidden" name="cid" value="<?php $post->cid(); ?>"/>
                            <?php if ($options->markdown): ?>
                                <input type="hidden" name="markdown" value="<?php echo (!$post->have() || $post->isMarkdown) ? '1' : '0'; ?>" data-write-markdown="1"/>
                            <?php endif; ?>

                            <button type="button" id="btn-preview" class="px-4 py-2 bg-white border border-gray-300 text-discord-text hover:bg-gray-50 transition-colors text-sm font-medium">
                                <i class="fas fa-eye mr-1"></i> <?php _e('预览'); ?>
                            </button>
                            <button type="submit" name="do" value="save" id="btn-save" class="px-4 py-2 bg-white border border-gray-300 text-discord-text hover:bg-gray-50 transition-colors text-sm font-medium">
                                <i class="fas fa-save mr-1"></i> <?php _e('保存草稿'); ?>
                            </button>
                            <button type="submit" name="do" value="publish" id="btn-submit" class="px-6 py-2 bg-discord-accent text-white font-medium hover:bg-blue-600 transition-colors text-sm">
                                <i class="fas fa-paper-plane mr-1"></i> <?php _e('发布文章'); ?>
                            </button>
                        </div>
                    </div>

                    <?php \Typecho\Plugin::factory('admin/write-post.php')->call('content', $post); ?>
                </div>

                <!-- Sidebar Options -->
                <div id="write-sidebar" class="lg:w-96 flex-shrink-0 flex flex-col">
                    <!-- Tabs Header -->
                    <div class="flex items-center space-x-1 mb-4 typecho-option-tabs bg-gray-100 p-1 select-none">
                         <button type="button" class="flex-1 py-2 text-sm font-medium text-discord-text bg-white focus:outline-none transition-all duration-200" data-target="#tab-advance"><?php _e('设置'); ?></button>
                         <button type="button" class="flex-1 py-2 text-sm font-medium text-gray-500 hover:text-discord-text focus:outline-none transition-all duration-200" id="tab-files-btn" data-target="#tab-files"><?php _e('附件'); ?></button>
                    </div>

                    <!-- Tab Content Container -->
                    <div class="bg-white border border-gray-100 overflow-hidden flex-1">
                        <!--
                          侧栏分组：发布（日期 / 公开度 / 写作格式）→ 分类与标签 →
                          高级选项（折叠）→ 自定义字段（custom-fields.php 自带折叠外壳）。
                          字段名与提交顺序都保持原样，只调整了分组与可见性。
                        -->
                        <div id="tab-advance" class="p-5 space-y-5 tab-content h-full overflow-y-auto custom-scrollbar">
                            <!-- 发布 -->
                            <section class="moflow-write-group" aria-labelledby="moflow-group-publish">
                                <h3 class="moflow-write-group-title" id="moflow-group-publish"><?php _e('发布'); ?></h3>

                                <div class="moflow-write-field group">
                                    <label for="date" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 group-focus-within:text-discord-accent transition-colors"><?php _e('发布日期'); ?></label>
                                    <div class="relative">
                                        <input class="w-full pl-3 pr-10 py-2.5 bg-gray-50 border border-gray-200 text-sm text-discord-text focus:outline-none focus:border-discord-accent focus:bg-white focus:ring-2 focus:ring-discord-accent/10 transition-all" type="text" name="date" id="date" autocomplete="off"
                                              value="<?php $post->have() && $post->created > 0 ? $post->date('Y-m-d H:i') : ''; ?>"/>
                                        <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none text-gray-400">
                                            <i class="far fa-calendar-alt"></i>
                                        </div>
                                    </div>
                                </div>

                                <?php if ($user->pass('editor', true)): ?>
                                    <div class="moflow-write-field">
                                        <label for="visibility" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2"><?php _e('公开度'); ?></label>
                                        <select id="visibility" name="visibility" class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 text-sm text-discord-text focus:outline-none focus:border-discord-accent focus:bg-white transition-colors">
                                            <option value="publish"<?php if (($post->status == 'publish' && !$post->password) || !$post->status): ?> selected<?php endif; ?>><?php _e('公开'); ?></option>
                                            <option value="hidden"<?php if ($post->status == 'hidden'): ?> selected<?php endif; ?>><?php _e('隐藏'); ?></option>
                                            <option value="password"<?php if (strlen($post->password ?? '') > 0): ?> selected<?php endif; ?>><?php _e('密码保护'); ?></option>
                                            <option value="private"<?php if ($post->status == 'private'): ?> selected<?php endif; ?>><?php _e('私密'); ?></option>
                                            <option value="waiting"<?php if (!$user->pass('editor', true) || $post->status == 'waiting'): ?> selected<?php endif; ?>><?php _e('待审核'); ?></option>
                                        </select>

                                        <div id="post-password" class="mt-2 <?php if (strlen($post->password ?? '') == 0): ?>hidden<?php endif; ?>">
                                            <input type="text" name="password" id="protect-pwd" class="w-full px-3 py-2 bg-gray-50 border border-gray-200 text-sm focus:outline-none focus:border-discord-accent" value="<?php $post->password(); ?>" placeholder="<?php _e('内容密码'); ?>" autocomplete="off"/>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php if ($options->markdown): ?>
                                    <div class="moflow-write-field">
                                        <label class="flex items-center text-sm text-discord-text cursor-pointer">
                                            <input id="use-markdown" type="checkbox" class="mr-2 text-discord-accent focus:ring-discord-accent" <?php if (!$post->have() || $post->isMarkdown): ?>checked="true"<?php endif; ?> />
                                            <span><?php _e('使用 Markdown 撰写'); ?></span>
                                        </label>
                                    </div>
                                <?php endif; ?>
                            </section>

                            <!-- 分类与标签 -->
                            <section class="moflow-write-group" aria-labelledby="moflow-group-meta">
                                <h3 class="moflow-write-group-title" id="moflow-group-meta"><?php _e('分类与标签'); ?></h3>

                                <div class="moflow-write-field">
                                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2"><?php _e('分类'); ?></label>
                                    <div class="bg-gray-50 border border-gray-200 p-3 max-h-48 overflow-y-auto custom-scrollbar">
                                        <?php \Widget\Metas\Category\Rows::alloc()->to($category); ?>
                                        <ul class="space-y-2">
                                            <?php $categories = array_column($post->categories, 'mid'); ?>
                                            <?php while ($category->next()): ?>
                                                <li class="flex items-center group">
                                                    <?php echo str_repeat('<span class="w-4 inline-block"></span>', $category->levels); ?>
                                                    <div class="relative flex items-center">
                                                        <input type="checkbox" id="category-<?php $category->mid(); ?>" value="<?php $category->mid(); ?>" name="category[]" class="peer h-4 w-4 border-gray-300 text-discord-accent focus:ring-discord-accent cursor-pointer transition-all" <?php if (in_array($category->mid, $categories)): ?>checked="true"<?php endif; ?>/>
                                                        <label for="category-<?php $category->mid(); ?>" class="ml-2 text-sm text-gray-700 peer-checked:text-discord-text peer-checked:font-medium cursor-pointer select-none transition-colors"><?php $category->name(); ?></label>
                                                    </div>
                                                </li>
                                            <?php endwhile; ?>
                                        </ul>
                                    </div>
                                </div>

                                <div class="moflow-write-field group">
                                    <label for="tags" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2 group-focus-within:text-discord-accent transition-colors"><?php _e('标签'); ?></label>
                                    <input id="tags" name="tags" type="text" value="<?php $post->have() ? $post->tags(',', false) : ''; ?>" placeholder="<?php _e('输入标签，回车添加'); ?>" class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 text-sm focus:outline-none focus:border-discord-accent focus:bg-white focus:ring-2 focus:ring-discord-accent/10 transition-all"/>
                                </div>

                                <?php \Typecho\Plugin::factory('admin/write-post.php')->call('option', $post); ?>
                            </section>

                            <!-- 高级选项：默认折叠，与「发布」里高频项分开 -->
                            <details id="advance-panel" class="moflow-write-group moflow-write-group--folded group">
                                <summary class="moflow-write-group-title moflow-write-group-summary">
                                    <span><?php _e('高级选项'); ?></span>
                                    <i class="fas fa-chevron-right moflow-write-group-chevron" aria-hidden="true"></i>
                                </summary>

                                <div class="moflow-write-group-body space-y-5">
                                    <div class="moflow-write-field">
                                        <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2"><?php _e('权限控制'); ?></label>
                                        <ul class="space-y-2">
                                            <li class="flex items-center">
                                                <input id="allowComment" name="allowComment" type="checkbox" value="1" class="mr-2 text-discord-accent focus:ring-discord-accent" <?php if ($post->allow('comment')): ?>checked="true"<?php endif; ?> />
                                                <label for="allowComment" class="text-sm text-discord-text"><?php _e('允许评论'); ?></label>
                                            </li>
                                            <li class="flex items-center">
                                                <input id="allowPing" name="allowPing" type="checkbox" value="1" class="mr-2 text-discord-accent focus:ring-discord-accent" <?php if ($post->allow('ping')): ?>checked="true"<?php endif; ?> />
                                                <label for="allowPing" class="text-sm text-discord-text"><?php _e('允许被引用'); ?></label>
                                            </li>
                                            <li class="flex items-center">
                                                <input id="allowFeed" name="allowFeed" type="checkbox" value="1" class="mr-2 text-discord-accent focus:ring-discord-accent" <?php if ($post->allow('feed')): ?>checked="true"<?php endif; ?> />
                                                <label for="allowFeed" class="text-sm text-discord-text"><?php _e('允许在聚合中出现'); ?></label>
                                            </li>
                                        </ul>
                                    </div>

                                    <div class="moflow-write-field">
                                        <label for="trackback" class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-2"><?php _e('引用通告'); ?></label>
                                        <textarea id="trackback" class="w-full px-3 py-2 bg-gray-50 border border-gray-200 text-sm focus:outline-none focus:border-discord-accent" name="trackback" rows="2"></textarea>
                                        <p class="text-xs text-gray-500 mt-1"><?php _e('每一行一个引用地址, 用回车隔开'); ?></p>
                                    </div>

                                    <?php \Typecho\Plugin::factory('admin/write-post.php')->call('advanceOption', $post); ?>
                                </div>
                            </details>

                            <!-- 自定义字段：外壳（折叠）由 custom-fields.php 输出 -->
                            <?php include 'custom-fields.php'; ?>

                            <?php if ($post->have()): ?>
                                <?php $modified = new \Typecho\Date($post->modified); ?>
                                <div class="moflow-write-group-meta text-xs text-gray-400">
                                    <p class="mb-1"><?php _e('作者:'); ?> <a href="<?php $options->adminUrl('manage-posts.php?uid=' . $post->author->uid); ?>" class="text-discord-accent hover:underline"><?php $post->author->screenName(); ?></a></p>
                                    <p><?php _e('最后更新: %s', $modified->word()); ?></p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div id="tab-files" class="p-5 hidden tab-content h-full overflow-y-auto custom-scrollbar">
                            <?php include 'file-upload.php'; ?>
                        </div>
                    </div>
                </div>
             </form>
        </div>
    </div>
    
    <!-- Footer自然跟随内容 -->
    <?php include 'copyright.php'; ?>
</main>

<?php
include 'common-js.php';
include 'form-js.php';
include 'write-js.php';
// 本地草稿：localStorage 副本 + 恢复提示，与上面的服务端保存共存
include 'draft-js.php';

\Typecho\Plugin::factory('admin/write-post.php')->trigger($plugged)->call('richEditor', $post);
if (!$plugged) {
    include 'editor-js.php';
}

include 'file-upload-js.php';
include 'custom-fields-js.php';
\Typecho\Plugin::factory('admin/write-post.php')->call('bottom', $post);
include 'footer.php';
?>
