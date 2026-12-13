<?php
include 'common.php';
include 'header.php';
include 'menu.php';

$stat = \Widget\Stat::alloc();

// 权限预检查
// 只读演示账号不显示写入口
$moflowReadonly = defined('MOFLOW_READONLY') && MOFLOW_READONLY;
$canWrite = $user->pass('contributor', true) && !$moflowReadonly;
$canEdit  = $user->pass('editor', true);

/**
 * 获取最近 7 天的文章与评论趋势。
 *
 * 原实现按天循环执行 7×2=14 次 COUNT 查询，每次控制台加载都要跑一遍。
 * 现改为「2 次区间查询 + PHP 端按日分桶」：只取 created 一列，
 * 在内存里归入 7 个桶，结果完全一致，但查询次数从 14 降到 2。
 * 以服务器本地时区 dayStart 计算，与原 strtotime('Y-m-d ...') 口径一致。
 */
$db = \Typecho\Db::get();
$days = [];
$dayIndex = [];
for ($i = 6; $i >= 0; $i--) {
    $ts = strtotime("-{$i} days");
    $dayKey = date('Y-m-d', $ts);
    $dayIndex[$dayKey] = count($days);
    $days[] = date('m/d', $ts);
}

$postsData = array_fill(0, 7, 0);
$commentsData = array_fill(0, 7, 0);
$startTime = strtotime(date('Y-m-d', strtotime('-6 days')) . ' 00:00:00');
$endTime = strtotime(date('Y-m-d') . ' 23:59:59');

/** 把查询结果按 created 日期累加到对应桶 */
$bucket = function ($rows, array &$target) use ($dayIndex) {
    foreach ($rows as $row) {
        $row = (array) $row;
        $created = isset($row['created']) ? (int) $row['created'] : 0;
        $key = date('Y-m-d', $created);
        if ($created > 0 && isset($dayIndex[$key])) {
            $target[$dayIndex[$key]]++;
        }
    }
};

$bucket($db->fetchAll($db->select('created')
    ->from('table.contents')
    ->where('type = ?', 'post')
    ->where('status = ?', 'publish')
    ->where('created >= ?', $startTime)
    ->where('created <= ?', $endTime)), $postsData);

$bucket($db->fetchAll($db->select('created')
    ->from('table.comments')
    ->where('status = ?', 'approved')
    ->where('created >= ?', $startTime)
    ->where('created <= ?', $endTime)), $commentsData);

// 近 7 天合计：统计区那行「近 7 天 +N」直接用分桶结果，不再额外查询
$weekPosts = array_sum($postsData);
$weekComments = array_sum($commentsData);
$hasRecentActivity = $weekPosts > 0 || $weekComments > 0;
// 迷你柱的高度按最大值归一化；全为零时不分母
$trendMax = max(1, max($postsData), max($commentsData));

if (!function_exists('booadminWordCount')) {
    /**
     * 文章字数：中文/日文/韩文按字算，其余按词算。
     * 先去掉 Typecho 的 <!--markdown--> / <!--more--> 标记、HTML 标签与图片语法，
     * 免得把标记和图片地址算进字数。
     */
    function booadminWordCount($text)
    {
        $text = preg_replace('/<!--.*?-->/s', '', (string) $text);
        $text = preg_replace('/!\[[^\]]*\]\([^)]*\)/u', '', $text);
        $text = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $text);
        $text = strip_tags($text);

        $cjkPattern = '/[\x{4e00}-\x{9fff}\x{3040}-\x{30ff}\x{ac00}-\x{d7af}]/u';
        $cjk = preg_match_all($cjkPattern, $text);
        $rest = preg_replace($cjkPattern, ' ', $text);
        $words = preg_match_all('/[A-Za-z0-9]+/u', $rest);

        return (int) $cjk + (int) $words;
    }
}

// 最近文章的字数、阅读量与分类。Recent 组件只取列表列，既不含正文也不读自定义字段，
// 所以按同样的筛选与排序补几条查询（正文一条、views 字段一条、分类一条），不在循环里逐篇查。
$recentPageSize = 8;
$recentMeta = [];
$recentRows = $db->fetchAll($db->select('table.contents.cid', 'table.contents.text')
    ->from('table.contents')
    ->where('table.contents.type = ?', 'post')
    ->where('table.contents.status = ?', 'publish')
    ->where('table.contents.created < ?', $options->time)
    ->order('table.contents.created', \Typecho\Db::SORT_DESC)
    ->limit($recentPageSize));

foreach ($recentRows as $row) {
    $recentMeta[(int) $row['cid']] = ['words' => booadminWordCount($row['text']), 'views' => 0, 'cats' => []];
}

// 阅读量来自 MoFlow 主题写进自定义字段的 views；换主题后这个字段可能不存在，
// 整列就不显示，而不是给每篇都摆一个 0。
$hasViews = false;
if (!empty($recentMeta)) {
    $viewRows = $db->fetchAll($db->select('cid', 'str_value')
        ->from('table.fields')
        ->where('name = ?', 'views')
        ->where('cid IN ?', array_keys($recentMeta)));

    foreach ($viewRows as $row) {
        $cid = (int) $row['cid'];
        if (isset($recentMeta[$cid])) {
            $recentMeta[$cid]['views'] = (int) $row['str_value'];
            $hasViews = true;
        }
    }

    // 分类：relationships + metas，只认 type='category'（同一张表里的 tag 不算）
    $catRows = $db->fetchAll($db->select('table.relationships.cid', 'table.metas.name')
        ->from('table.relationships')
        ->join('table.metas', 'table.metas.mid = table.relationships.mid', \Typecho\Db::INNER_JOIN)
        ->where('table.metas.type = ?', 'category')
        ->where('table.relationships.cid IN ?', array_keys($recentMeta))
        ->order('table.relationships.mid', \Typecho\Db::SORT_ASC));

    foreach ($catRows as $row) {
        $cid = (int) $row['cid'];
        if (isset($recentMeta[$cid])) {
            $recentMeta[$cid]['cats'][] = (string) $row['name'];
        }
    }
}
?>
<main class="flex-1 flex flex-col overflow-hidden">
    <!-- Top Header -->
    <header class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6 z-10">
        <div class="flex items-center text-discord-muted">
            <button id="mobile-menu-btn" class="mr-4 md:hidden text-discord-text focus:outline-none">
                <i class="fas fa-bars"></i>
            </button>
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
    <div class="flex-1 overflow-y-auto p-4 md:p-8">
        <div class="w-full mx-auto moflow-dash" id="booadmin-content">

            <?php
            // 页头 kicker 用服务器本地日期（与下方趋势图的分桶口径一致）
            $weekdays = ['日', '一', '二', '三', '四', '五', '六'];
            $todayLabel = date('Y 年 n 月 j 日') . ' · 星期' . $weekdays[(int) date('w')];

            // 待办导向：原文案是「目前有 N 篇文章, 并有 M 条评论在 K 个分类中」这类
            // 统计陈述，对日常运营没有行动价值。改为直接列出需要处理的事，
            // 全部为零时给一句安心的提示。
            // 口径：本页所有数字都按「全站」算（publishedPostsNum / waitingCommentsNum …），
            // 与下面近 7 天的分桶查询（没有作者过滤）保持一致；my* 只算当前用户，
            // 混着用会出现「文章 3 篇，近 7 天 +5」这种自相矛盾的一行。
            $todoWaitingComments = (int) $stat->waitingCommentsNum;
            $todoDrafts = (int) $stat->draftPostsNum;
            $todoWaitingPosts = (int) $stat->waitingPostsNum;
            $todoTotal = $todoWaitingComments + $todoDrafts + $todoWaitingPosts;
            ?>
            <!-- 页头：欢迎 + 待办 + 主操作，无底无框 -->
            <section class="moflow-dash-head">
                <div class="moflow-dash-head-text">
                    <p class="moflow-dash-kicker"><?php echo $todayLabel; ?></p>
                    <h1 class="moflow-dash-title"><?php _e('欢迎回来，%s', $user->screenName); ?></h1>
                    <?php if ($todoTotal > 0): ?>
                    <p class="moflow-dash-sub">
                        <?php _e('待你处理'); ?>
                        <?php if ($canEdit && $todoWaitingComments > 0): ?>
                        <a href="<?php $options->adminUrl('manage-comments.php?status=waiting'); ?>"><?php _e('待审评论'); ?> <?php echo $todoWaitingComments; ?></a>
                        <?php endif; ?>
                        <?php if ($canWrite && $todoDrafts > 0): ?>
                        <a href="<?php $options->adminUrl('manage-posts.php?status=draft'); ?>"><?php _e('草稿'); ?> <?php echo $todoDrafts; ?></a>
                        <?php endif; ?>
                        <?php if ($canEdit && $todoWaitingPosts > 0): ?>
                        <a href="<?php $options->adminUrl('manage-posts.php?status=waiting'); ?>"><?php _e('待审文章'); ?> <?php echo $todoWaitingPosts; ?></a>
                        <?php endif; ?>
                    </p>
                    <?php else: ?>
                    <p class="moflow-dash-sub"><?php _e('没有待办事项，最近的内容在下方。'); ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($canWrite): ?>
                <a href="<?php $options->adminUrl('write-post.php'); ?>" class="moflow-dash-cta">
                    <i class="fas fa-pen"></i><?php _e('撰写新文章'); ?>
                </a>
                <?php endif; ?>
            </section>

            <!-- 数据：四个数字一行，不画框线 -->
            <section class="moflow-dash-stats" aria-label="<?php _e('站点数据'); ?>">
                <div class="moflow-stat<?php echo $stat->publishedPostsNum > 0 ? '' : ' is-zero'; ?>">
                    <span class="moflow-stat-num"><?php echo $stat->publishedPostsNum; ?></span>
                    <span class="moflow-stat-label"><?php _e('文章'); ?></span>
                    <span class="moflow-stat-delta"><?php echo $weekPosts > 0 ? _t('近 7 天 +%d', $weekPosts) : _t('近 7 天 0'); ?></span>
                </div>
                <div class="moflow-stat<?php echo $stat->publishedCommentsNum > 0 ? '' : ' is-zero'; ?>">
                    <span class="moflow-stat-num"><?php echo $stat->publishedCommentsNum; ?></span>
                    <span class="moflow-stat-label"><?php _e('评论'); ?></span>
                    <span class="moflow-stat-delta"><?php echo $weekComments > 0 ? _t('近 7 天 +%d', $weekComments) : _t('近 7 天 0'); ?></span>
                </div>
                <?php if ($canEdit && $stat->waitingCommentsNum > 0): ?>
                <a href="<?php $options->adminUrl('manage-comments.php?status=waiting'); ?>" class="moflow-stat is-link">
                    <span class="moflow-stat-num"><?php echo $stat->waitingCommentsNum; ?></span>
                    <span class="moflow-stat-label"><?php _e('待审'); ?></span>
                </a>
                <?php else: ?>
                <div class="moflow-stat is-zero">
                    <span class="moflow-stat-num"><?php echo $stat->waitingCommentsNum; ?></span>
                    <span class="moflow-stat-label"><?php _e('待审'); ?></span>
                </div>
                <?php endif; ?>
                <div class="moflow-stat<?php echo $stat->categoriesNum > 0 ? '' : ' is-zero'; ?>">
                    <span class="moflow-stat-num"><?php echo $stat->categoriesNum; ?></span>
                    <span class="moflow-stat-label"><?php _e('分类'); ?></span>
                </div>
            </section>

            <!-- 图表：趋势 2 : 分布 1 -->
            <section class="moflow-dash-grid moflow-dash-grid-charts">
                <div class="moflow-block">
                    <div class="moflow-block-head">
                        <h2 class="moflow-block-title"><?php _e('内容趋势'); ?></h2>
                        <div class="moflow-legend">
                            <span><i class="moflow-dot" style="background: var(--booadmin-chart-posts)"></i><?php _e('文章'); ?></span>
                            <span><i class="moflow-dot" style="background: var(--booadmin-chart-comments)"></i><?php _e('评论'); ?></span>
                        </div>
                    </div>
                    <?php if ($hasRecentActivity): ?>
                    <div class="moflow-trend">
                        <?php foreach ($days as $i => $day): ?>
                        <?php $dayTotal = $postsData[$i] + $commentsData[$i]; ?>
                        <div class="moflow-trend-cell" tabindex="0" title="<?php echo htmlspecialchars(_t('%s · 文章 %d · 评论 %d', $day, $postsData[$i], $commentsData[$i]), ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars(_t('%s，文章 %d 篇，评论 %d 条', $day, $postsData[$i], $commentsData[$i]), ENT_QUOTES, 'UTF-8'); ?>">
                            <span class="moflow-trend-tip" aria-hidden="true"><?php echo htmlspecialchars(_t('%s · 文章 %d · 评论 %d', $day, $postsData[$i], $commentsData[$i]), ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="moflow-trend-sum<?php echo $dayTotal > 0 ? '' : ' is-zero'; ?>"><?php echo $dayTotal > 0 ? $dayTotal : '·'; ?></span>
                            <div class="moflow-trend-bars">
                                <i class="moflow-trend-bar<?php echo $postsData[$i] > 0 ? '' : ' is-zero'; ?>" style="height: <?php echo round($postsData[$i] / $trendMax * 100); ?>%"></i>
                                <i class="moflow-trend-bar is-comments<?php echo $commentsData[$i] > 0 ? '' : ' is-zero'; ?>" style="height: <?php echo round($commentsData[$i] / $trendMax * 100); ?>%"></i>
                            </div>
                            <span class="moflow-trend-day"><?php echo $day; ?></span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="moflow-trend is-empty">
                        <p class="moflow-empty"><?php _e('近 7 天没有新的文章或评论'); ?></p>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="moflow-block">
                    <div class="moflow-block-head">
                        <h2 class="moflow-block-title"><?php _e('内容分布'); ?></h2>
                    </div>
                    <div id="distribution-chart" class="moflow-chart moflow-chart-pie"></div>
                    <div class="moflow-legend moflow-legend-row">
                        <span><i class="moflow-dot" style="background: var(--booadmin-chart-posts)"></i><?php _e('文章'); ?></span>
                        <span><i class="moflow-dot" style="background: var(--booadmin-chart-comments)"></i><?php _e('评论'); ?></span>
                        <span><i class="moflow-dot" style="background: var(--booadmin-chart-warn)"></i><?php _e('分类'); ?></span>
                        <span><i class="moflow-dot" style="background: var(--booadmin-chart-danger)"></i><?php _e('待审'); ?></span>
                    </div>
                </div>
            </section>

            <!-- 列表：最近文章占满整行，最新回复在下方排成两列。
                 左右并排时两栏都太窄（标题列 476–690px、回复栏 326–359px），视觉上挤 -->
            <section class="moflow-dash-grid moflow-dash-lists">
                <div class="moflow-block">
                    <div class="moflow-block-head">
                        <h2 class="moflow-block-title"><?php _e('最近文章'); ?></h2>
                        <?php if ($canWrite): ?><a href="<?php $options->adminUrl('write-post.php'); ?>" class="moflow-more"><?php _e('写文章'); ?></a><?php endif; ?>
                    </div>
                    <table class="moflow-table">
                        <thead>
                            <tr>
                                <th scope="col"><?php _e('标题'); ?></th>
                                <th scope="col" class="col-cat"><?php _e('分类'); ?></th>
                                <th scope="col" class="col-num"><?php _e('字数'); ?></th>
                                <?php if ($hasViews): ?><th scope="col" class="col-num"><?php _e('阅读'); ?></th><?php endif; ?>
                                <th scope="col" class="col-date"><?php _e('日期'); ?></th>
                                <th scope="col" class="col-act"><?php _e('操作'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php \Widget\Contents\Post\Recent::alloc('pageSize=' . $recentPageSize)->to($posts); ?>
                            <?php if ($posts->have()): ?>
                                <?php while ($posts->next()): ?>
                                    <?php $meta = $recentMeta[(int) $posts->cid] ?? ['words' => 0, 'views' => 0, 'cats' => []]; ?>
                                    <tr>
                                        <td class="col-title">
                                            <?php // 核心 Contents::title() 是原样 echo，写入侧也不过滤：这里必须自己转义 ?>
                                            <a href="<?php $posts->permalink(); ?>"><?php echo htmlspecialchars((string) $posts->title, ENT_QUOTES, 'UTF-8'); ?></a>
                                        </td>
                                        <td class="col-cat">
                                            <?php if (!empty($meta['cats'])): ?>
                                                <span title="<?php echo htmlspecialchars(implode('、', $meta['cats']), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($meta['cats'][0], ENT_QUOTES, 'UTF-8'); ?></span><?php if (count($meta['cats']) > 1): ?><span class="moflow-cat-more">+<?php echo count($meta['cats']) - 1; ?></span><?php endif; ?>
                                            <?php else: ?>
                                                <span class="moflow-cat-none"><?php _e('未分类'); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="col-num"><?php echo $meta['words']; ?></td>
                                        <?php if ($hasViews): ?><td class="col-num"><?php echo $meta['views']; ?></td><?php endif; ?>
                                        <td class="col-date"><?php $posts->date('Y-m-d'); ?></td>
                                        <td class="col-act">
                                            <?php if ($canEdit || ($canWrite && $posts->authorId == $user->uid)): ?>
                                            <a href="<?php $options->adminUrl('write-post.php?cid=' . $posts->cid); ?>" class="moflow-icon-btn" title="<?php _e('编辑'); ?>"><i class="fas fa-pencil-alt"></i></a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="<?php echo $hasViews ? 6 : 5; ?>" class="col-empty"><?php _e('暂时没有文章'); ?></td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="moflow-block">
                    <div class="moflow-block-head">
                        <h2 class="moflow-block-title"><?php _e('最新回复'); ?></h2>
                    </div>
                    <div class="moflow-replies">
                        <?php \Widget\Comments\Recent::alloc('pageSize=5')->to($comments); ?>
                        <?php if ($comments->have()): ?>
                            <?php while ($comments->next()): ?>
                                <article class="moflow-reply">
                                    <?php echo getAvatar($comments->mail, $comments->author, 40, 'comment-avatar'); ?>
                                    <div class="moflow-reply-body">
                                        <p class="moflow-reply-meta">
                                            <?php // author() 是输出型方法（自己 echo 一个 <a>），转义它等于转义 null：
                                            // 取属性、在这里统一转义，昵称才是纯文本节点 ?>
                                            <span class="moflow-reply-author"><?php echo htmlspecialchars((string) $comments->author, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span class="moflow-reply-date"><?php $comments->date('m-d'); ?></span>
                                        </p>
                                        <p class="moflow-reply-on">
                                            <?php _e('在'); ?> <a href="<?php $comments->permalink(); ?>"><?php $comments->title(); ?></a>
                                        </p>
                                        <p class="moflow-reply-excerpt"><?php $comments->excerpt(60, '...'); ?></p>
                                    </div>
                                </article>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <p class="moflow-empty"><?php _e('暂时没有回复'); ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($canEdit): ?>
                    <a href="<?php $options->adminUrl('manage-comments.php'); ?>" class="moflow-more moflow-more-block"><?php _e('查看所有评论'); ?><i class="fas fa-arrow-right"></i></a>
                    <?php endif; ?>
                </div>
            </section>

            <!-- 官方动态 -->
            <section class="moflow-block moflow-dash-news">
                <div class="moflow-block-head">
                    <h2 class="moflow-block-title"><?php _e('Typecho 官方动态'); ?></h2>
                    <a href="https://typecho.org" target="_blank" rel="noopener noreferrer" class="moflow-more"><?php _e('访问官网'); ?><i class="fas fa-arrow-up-right-from-square"></i></a>
                </div>
                <div id="typecho-message">
                    <div class="moflow-news" id="typecho-news-grid">
                        <div class="moflow-news-item">
                            <span class="moflow-news-skeleton moflow-news-skeleton-title"></span>
                            <span class="moflow-news-skeleton moflow-news-skeleton-meta"></span>
                        </div>
                    </div>
                </div>
            </section>

        </div>
    </div>
    <!-- Footer在main内部 -->
    <?php include 'copyright.php'; ?>
</main>
<?php
include 'common-js.php';
?>
<script>
    /**
     * 三个彼此独立的模块：图表 / 官方动态 / 版本检查。
     * 任一模块异常（例如 ECharts CDN 不可达）都不会阻断其余模块，
     * 避免第三方资源故障导致整个控制台脚本级联失效。
     */
    (function () {
        function module(name, init) {
            $(function () {
                try {
                    init();
                } catch (e) {
                    if (window.console && typeof console.error === 'function') {
                        console.error('[BooAdmin] 控制台模块失败: ' + name, e);
                    }
                }
            });
        }

        // 图表数据由 booadminJson() 注入，杜绝脚本标签被提前闭合与字符串逃逸
        // （近 7 天的分桶数据已在 PHP 里渲染成迷你柱，这里只留分布饼图用到的计数）

        // 输出编码统一委托内核，本页不再自带第 N 套实现。
        // 别名用 sec 而非 html，避免与 renderNews() 里表示「HTML 片段字符串」的
        // 局部变量 html 混淆（不同作用域，但同名会让维护者误判）。
        var sec = BooAdmin.html;
        function esc(value) { return sec.esc(value); }
        function safeUrl(url) { return sec.httpUrl(url); }

        /**
         * 带 TTL 的 sessionStorage 封装。
         * 缓存一律以 {t: 时间戳, d: 数据} 形式存储，过期自动丢弃；
         * 旧格式（纯 JSON 数组/对象）没有 t 字段，会被判定为过期并重新拉取。
         */
        var CACHE_TTL = 60 * 60 * 1000; // 1 小时
        function cacheGet(key) {
            try {
                if (!window.sessionStorage) { return null; }
                var raw = sessionStorage.getItem(key);
                if (!raw) { return null; }
                var box = JSON.parse(raw);
                if (!box || typeof box.t !== 'number' || (Date.now() - box.t) > CACHE_TTL) {
                    sessionStorage.removeItem(key);
                    return null;
                }
                return box.d;
            } catch (e) {
                return null;
            }
        }
        function cacheSet(key, data) {
            try {
                if (window.sessionStorage) {
                    sessionStorage.setItem(key, JSON.stringify({ t: Date.now(), d: data }));
                }
            } catch (e) {
                // 配额耗尽 / 隐私模式：忽略，仅失去缓存
            }
        }

        module('charts', function () {
        // 趋势图已经是页面里的迷你柱（PHP 直接出 HTML，不依赖脚本），
        // 这里只剩分布饼图需要 ECharts。ECharts 由 CDN 以 defer 加载；
        // 不可用时给出占位而非抛 ReferenceError
        if (typeof window.echarts === 'undefined') {
            $('#distribution-chart').html(
                '<div class="booadmin-chart-unavailable"><?php _e('图表组件加载失败，请检查网络后刷新。'); ?></div>'
            );
            return;
        }

        // 图表颜色是初始化时从 CSS 变量读的静态值，深浅色切换后必须重绘，
        // 否则扩散动画揭示出来的新主题里图表还是旧配色。整段包成函数复用。
        var distributionChart = null;
        function renderCharts() {

        var css = getComputedStyle(document.documentElement);
        var chartColor = {
            tooltipBg: css.getPropertyValue('--booadmin-chart-tooltip-bg').trim() || 'rgba(255,255,255,0.95)',
            border: css.getPropertyValue('--booadmin-border').trim() || '#e5e7eb',
            text: css.getPropertyValue('--booadmin-chart-text').trim() || '#374151',
            axis: css.getPropertyValue('--booadmin-chart-axis').trim() || '#9ca3af',
            grid: css.getPropertyValue('--booadmin-chart-grid').trim() || '#f3f4f6',
            posts: css.getPropertyValue('--booadmin-chart-posts').trim() || '#5865F2',
            postsSoft: css.getPropertyValue('--booadmin-chart-posts-soft').trim() || 'rgba(88, 101, 242, 0.3)',
            postsFade: css.getPropertyValue('--booadmin-chart-posts-fade').trim() || 'rgba(88, 101, 242, 0.05)',
            comments: css.getPropertyValue('--booadmin-chart-comments').trim() || '#3BA55C',
            commentsSoft: css.getPropertyValue('--booadmin-chart-comments-soft').trim() || 'rgba(59, 165, 92, 0.2)',
            commentsFade: css.getPropertyValue('--booadmin-chart-comments-fade').trim() || 'rgba(59, 165, 92, 0.02)',
            warn: css.getPropertyValue('--booadmin-chart-warn').trim() || '#FAA61A',
            danger: css.getPropertyValue('--booadmin-chart-danger').trim() || '#ED4245',
            surface: css.getPropertyValue('--booadmin-surface').trim() || '#ffffff'
        };
        
        // 分布图表配置（图例改由页面上的 HTML 图例承担，与趋势图同一套样式）
        var distributionOption = {
             tooltip: { trigger: 'item' },
             legend: { show: false },
             series: [
                 {
                     name: '内容统计',
                     type: 'pie',
                     radius: ['44%', '72%'],
                     center: ['50%', '50%'],
                     avoidLabelOverlap: false,
                     itemStyle: {
                         borderColor: chartColor.surface,
                         borderWidth: 1
                     },

                     label: { show: false, position: 'center' },
                     emphasis: {
                         label: { show: true, fontSize: '18', fontWeight: 'bold' }
                     },
                     labelLine: { show: false },
                     data: [
                         { value: <?php echo booadminJson((int) $stat->publishedPostsNum); ?>, name: <?php echo booadminJson(_t('文章')); ?>, itemStyle: { color: chartColor.posts } },
                         { value: <?php echo booadminJson((int) $stat->publishedCommentsNum); ?>, name: <?php echo booadminJson(_t('评论')); ?>, itemStyle: { color: chartColor.comments } },
                         { value: <?php echo booadminJson((int) $stat->categoriesNum); ?>, name: <?php echo booadminJson(_t('分类')); ?>, itemStyle: { color: chartColor.warn } },
                         { value: <?php echo booadminJson((int) $stat->waitingCommentsNum); ?>, name: <?php echo booadminJson(_t('待审')); ?>, itemStyle: { color: chartColor.danger } }
                     ]
                 }
             ]
         };

        var distributionEl = document.getElementById('distribution-chart');
        if (distributionEl) {
            distributionChart = echarts.init(distributionEl);
            distributionChart.setOption(distributionOption);
        }
        }

        renderCharts();

        // 窗口尺寸变化时重绘图表（只挂一次，主题重绘时不再重复注册）
        window.addEventListener('resize', function() {
            if (distributionChart) distributionChart.resize();
        });

        // 主题切换：先销毁再重建（echarts.init 对同一 DOM 重复调用只会警告并复用旧实例）
        document.addEventListener('moflow:themechange', function () {
            if (typeof window.echarts === 'undefined') return;
            var el = document.getElementById('distribution-chart');
            var inst = el && echarts.getInstanceByDom(el);
            if (inst) inst.dispose();
            distributionChart = null;
            renderCharts();
            // View Transition 快照阶段容器尺寸可能测不准，重启完成后按真实尺寸再校一次
            requestAnimationFrame(function () {
                if (distributionChart) distributionChart.resize();
            });
        });
        });

        module('news', function () {
        var newsGrid = $('#typecho-news-grid'),
            NEWS_CACHE_KEY = 'feed_v5';

        function renderNews(o) {
            var html = '';
            if (o && o.length) {
                for (var i = 0; i < o.length && i < 6; i++) {
                    var item = o[i];
                    html += '<a href="' + esc(safeUrl(item.link)) + '" target="_blank" rel="noopener noreferrer" class="moflow-news-item">' +
                        '<span class="moflow-news-title">' + esc(item.title) + '</span>' +
                        '<span class="moflow-news-meta">' + esc(item.date) + '</span></a>';
                }
            } else {
                html = emptyNews;
            }
            newsGrid.html(html);
            return html;
        }

        var emptyNews = '<p class="moflow-empty"><i class="fas fa-inbox"></i><?php _e('暂无动态'); ?></p>';

        /**
         * 缓存只存结构化数据，绝不缓存渲染后的 HTML，
         * 避免 sessionStorage 被污染时整段 HTML 被直接回放造成 XSS。
         * cacheGet 带 TTL 与格式校验，非法/过期数据一律重新拉取。
         */
        var cached = cacheGet(NEWS_CACHE_KEY);

        if (Array.isArray(cached)) {
            renderNews(cached);
        } else {
            // 异步获取官方动态：带超时与失败兜底，避免后端慢请求阻塞页面
            $.ajax({
                url: '<?php $options->index('/action/ajax?do=feed'); ?>',
                type: 'GET',
                dataType: 'json',
                timeout: 5000,
                success: function (o) {
                    renderNews(o);
                    if (Array.isArray(o)) {
                        cacheSet(NEWS_CACHE_KEY, o);
                    }
                },
                error: function () {
                    // 获取失败（超时 / 网络错误）时直接显示占位，不再长时间停留在骨架
                    newsGrid.html(emptyNews);
                }
            });
        }
        });

        module('version', function () {
        var UPDATE_CACHE_KEY = 'update_v2';
        var update = cacheGet(UPDATE_CACHE_KEY);

        function applyUpdate(o) {
            if (!o || !o.available) {
                return;
            }

            // 版本号与链接均按纯文本/白名单处理
            var current = esc(o.current), latest = esc(o.latest), link = esc(safeUrl(o.link));
            var $banner = $('<div class="booadmin-update-banner p-3 mb-4 text-sm"><i class="fas fa-info-circle mr-1"></i> '
                + '<?php _e('您当前使用的版本是 %s'); ?>'.replace('%s', current)
                + ' <a href="' + link + '" target="_blank" rel="noopener noreferrer" class="booadmin-update-link font-bold underline ml-2">'
                + '<?php _e('官方最新版本是 %s'); ?>'.replace('%s', latest) + '</a></div>');

            // 原实现插入目标是 .typecho-page-main / .max-w-7xl，
            // 这两个类在 BooAdmin 模板中均不存在，导致横幅永远插不进 DOM。
            var $target = $('#booadmin-content');
            if ($target.length) {
                $target.prepend($banner);
            } else {
                $('.w-full.max-w-none.mx-auto').first().prepend($banner);
            }
        }

        if (update && typeof update === 'object') {
            applyUpdate(update);
        } else {
            // 版本检查同样异步并带超时，失败不影响页面其余部分
            $.ajax({
                url: '<?php $options->index('/action/ajax?do=checkVersion'); ?>',
                type: 'GET',
                dataType: 'json',
                timeout: 5000,
                success: function (o) {
                    applyUpdate(o);
                    if (o && typeof o === 'object') {
                        cacheSet(UPDATE_CACHE_KEY, o);
                    }
                },
                error: function () { /* 版本检查失败不阻塞页面 */ }
            });
        }
        });
    })();
</script>
<?php include 'footer.php'; ?>
