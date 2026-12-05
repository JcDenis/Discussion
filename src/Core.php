<?php

declare(strict_types=1);

namespace Dotclear\Plugin\Discussion;

use Dotclear\App;
use Dotclear\Database\Cursor;
use Dotclear\Database\MetaRecord;
use Dotclear\Database\Statement\JoinStatement;
use Dotclear\Database\Statement\SelectStatement;
use Dotclear\Database\Statement\UpdateStatement;
use Dotclear\Exception\PreconditionException;
use Dotclear\Helper\Date;
use Dotclear\Helper\Html\Form\Option;
use Dotclear\Helper\Html\Html;
use Dotclear\Interface\Core\BlogInterface;

/**
 * @brief       Discussion core class.
 * @ingroup     Discussion
 *
 * "resolver" is a comment that resolved a discussion.
 *
 * @author      Jean-Christian Paul Denis
 * @copyright   AGPL-3.0
 */
class Core
{
    public const DEFAULT_ARTIFACT = "\u{2713}";

    /**
     * @var     array<int, MetaRecord>  $resolvers  The posts/commments resolver stack
     */
    private static array $resolvers = [];

    /**
     * @var     array<string, int>  $stats  The statistics counters cache
     */
    private static array $stats = [];

    public static function getCategories(): MetaRecord
    {
        return App::blog()->getCategories(App::task()->checkContext('BACKEND') ? [] : ['start' => self::getRootCategory()]);
    }

    public static function getRootCategory(): int
    {
        return My::settings()->getInt('root_cat', false);
    }

    public static function getRootCategoryTitle(): string
    {
        if (self::hasRootCategory()) {
            $rs = App::blog()->getCategories(['cat_id' => self::getRootCategory()]);
            if (!$rs->isEmpty()) {
                $cat_title = $rs->strField('cat_title');
                if ($cat_title !== '') {
                    return $cat_title;
                }
            }
        }

        return __('Discussions');
    }

    public static function getRootCategoryUrl(): string
    {
        if (self::hasRootCategory()) {
            $rs = App::blog()->getCategories(['cat_id' => self::getRootCategory()]);
            if (!$rs->isEmpty()) {
                $cat_url = $rs->strField('cat_url');
                if ($cat_url !== '') {
                    return App::blog()->url() . App::url()->getURLFor('category', Html::sanitizeURL($cat_url));
                }
            }
        }

        return '';
    }

    public static function getRootCategoryDescription(): string
    {
        if (self::hasRootCategory()) {
            $rs = App::blog()->getCategories(['cat_id' => self::getRootCategory()]);
            if (!$rs->isEmpty()) {
                $cat_desc = $rs->strField('cat_desc');
                if ($cat_desc !== '') {
                    return $cat_desc;
                }
            }
        }

        return '';
    }

    public static function isRootCategory(int|string $id): bool
    {
        return self::getRootCategory() === (int) $id;
    }

    public static function hasRootCategory(): bool
    {
        return self::getRootCategory() !== 0;
    }

    /**
     * Returns an hierarchical categories combo.
     *
     * @return     array<Option>   The categories combo.
     */
    public static function getCategoriesCombo(): array
    {
        $categories_combo = [new Option(App::task()->checkContext('BACKEND') ? __('Do not limit') : __('Select a category'), '')];

        self::getRootCategory();

        $rs    = self::getCategories();
        $level = self::hasRootCategory() ? 1 : 0;

        while ($rs->fetch()) {
            $cat_id = $rs->intField('cat_id');
            if (!App::task()->checkContext('BACKEND') && self::isRootCategory($cat_id)) {
                continue;
            }

            $cat_level = $rs->intField('level') ?: 1;
            $cat_title = $rs->strField('cat_title');

            $option = new Option(
                str_repeat('&nbsp;', ($cat_level - $level) * 4) . Html::escapeHTML($cat_title),
                (string) $cat_id
            );
            if ($cat_level - $level !== 0) {
                $option->class('sub-option' . ($cat_level - $level));
            }

            $categories_combo[] = $option;
        }

        return $categories_combo;
    }

    public static function isDiscussionCategory(?int $cat_id): bool
    {
        if (is_null($cat_id)) {
            return false;
        }

        $rs = self::getCategories();
        while ($rs->fetch()) {
            $current_cat_id = $rs->intField('cat_id');
            if (self::isRootCategory($current_cat_id)) {
                continue;
            }

            if ($cat_id === $current_cat_id) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get user posts.
     *
     * @param   array<string, mixed> $params
     */
    public static function getUserPosts(array $params = [], bool $count_only = false): MetaRecord
    {
        $params['user_id'] = App::auth()->userID();

        return self::getPosts($params, $count_only);
    }

    /**
     * Get posts (started at root category).
     *
     * @param   array<string, mixed> $params
     */
    public static function getPosts(array $params = [], bool $count_only = false): MetaRecord
    {
        $params['cat_id'] = self::getRootCategory() . '?sub';

        return App::blog()->getPosts($params, $count_only);
    }

    public static function getComments(): MetaRecord
    {
        return MetaRecord::newFromArray([]);
    }

    /**
     * Get discussions categories IDs (root category and its children).
     *
     * @return  array<int, int>
     */
    public static function getDiscussionCategoriesIds(): array
    {
        return self::getCategoryIds(self::getRootCategory());
    }

    /**
     * Get a category ID and the IDs of its children.
     *
     * With 0, get all categories IDs.
     *
     * @return  array<int, int>
     */
    public static function getCategoryIds(int $cat_id): array
    {
        $ids = [];
        $rs  = App::blog()->getCategories(['start' => $cat_id]);
        while ($rs->fetch()) {
            $ids[] = $rs->intField('cat_id');
        }

        if ($cat_id !== 0 && !in_array($cat_id, $ids, true)) {
            $ids[] = $cat_id;
        }

        return $ids;
    }

    /**
     * Get the category used to count statistics.
     *
     * The given category if it is a discussions category (or the root category),
     * else the root category (0 if discussions are not limited to a category).
     */
    public static function getStatsCategory(mixed $cat_id): int
    {
        $cat_id = is_numeric($cat_id) ? (int) $cat_id : 0;

        return $cat_id !== 0 && (self::isRootCategory($cat_id) || self::isDiscussionCategory($cat_id)) ? $cat_id : self::getRootCategory();
    }

    /**
     * Count published discussions of a category and its children.
     *
     * @param   mixed   $cat_id     The category ID, see self::getStatsCategory()
     */
    public static function countEntries(mixed $cat_id = null): int
    {
        $cat_id = self::getStatsCategory($cat_id);
        $key    = 'entries' . $cat_id;
        if (!isset(self::$stats[$key])) {
            $params = [];
            if ($cat_id !== 0) {
                $params['cat_id'] = $cat_id . '?sub';
            }

            self::$stats[$key] = App::blog()->getPosts($params, true)->cardinal();
        }

        return self::$stats[$key];
    }

    /**
     * Count published comments (without trackbacks) of a category and its children.
     *
     * @param   mixed   $cat_id     The category ID, see self::getStatsCategory()
     */
    public static function countComments(mixed $cat_id = null): int
    {
        $cat_id = self::getStatsCategory($cat_id);
        $key    = 'comments' . $cat_id;
        if (!isset(self::$stats[$key])) {
            $params = self::getCommentsParams($cat_id);

            self::$stats[$key] = App::blog()->getComments($params, true)->cardinal();
        }

        return self::$stats[$key];
    }

    /**
     * Get comments parameters (without trackbacks) for a category and its children.
     *
     * @return  array<string, mixed>
     */
    public static function getCommentsParams(int $cat_id): array
    {
        $params = [
            'post_type'         => 'post',
            'comment_trackback' => 0,
        ];
        if ($cat_id !== 0) {
            $params['sql'] = 'AND P.cat_id ' . (new SelectStatement())->in(self::getCategoryIds($cat_id), 'int') . ' ';
        }

        return $params;
    }

    /**
     * Count enabled users with discussion permission on the blog.
     */
    public static function countUsers(): int
    {
        if (isset(self::$stats['users'])) {
            return self::$stats['users'];
        }

        $sql = new SelectStatement();
        $rs  = $sql
            ->columns([
                'U.user_id',
                'P.permissions',
            ])
            ->from($sql->as(App::db()->con()->prefix() . App::auth()::USER_TABLE_NAME, 'U'))
            ->join(
                (new JoinStatement())
                    ->from($sql->as(App::db()->con()->prefix() . App::auth()::PERMISSIONS_TABLE_NAME, 'P'))
                    ->on('U.user_id = P.user_id')
                    ->statement()
            )
            ->where('P.blog_id = ' . $sql->quote(App::blog()->id()))
            ->and('U.user_status = ' . App::status()->user()::ENABLED)
            ->select();

        $count = 0;
        if ($rs instanceof MetaRecord) {
            while ($rs->fetch()) {
                if (isset(App::auth()->parsePermissions($rs->strField('permissions', true))[My::id()])) {
                    ++$count;
                }
            }
        }

        return self::$stats['users'] = $count;
    }

    /**
     * Get latest discussions posts and comments for feed.
     *
     * Items are sorted by date, newest first.
     *
     * @return  array<int, array{type: string, id: int, post_id: int, dt: string}>
     */
    public static function getFeedItems(int $limit): array
    {
        $limit = max(1, $limit);
        $items = [];

        // Posts of discussions categories
        $params = [
            'no_content' => true,
            'order'      => 'post_dt DESC',
            'limit'      => $limit,
        ];
        if (self::hasRootCategory()) {
            $params['cat_id'] = self::getRootCategory() . '?sub';
        }

        $rs = App::blog()->getPosts($params);
        while ($rs->fetch()) {
            $items[] = [
                'type'    => 'post',
                'id'      => $rs->intField('post_id'),
                'post_id' => $rs->intField('post_id'),
                'dt'      => $rs->strField('post_dt'),
            ];
        }

        // Comments on posts of discussions categories
        $params = [
            'no_content'        => true,
            'post_type'         => 'post',
            'comment_trackback' => 0,
            'order'             => 'comment_dt DESC',
            'limit'             => $limit,
        ];
        if (self::hasRootCategory()) {
            $ids = self::getDiscussionCategoriesIds();
            if ($ids === []) {
                return [];
            }

            $params['sql'] = 'AND P.cat_id IN (' . implode(',', $ids) . ') ';
        }

        $rs = App::blog()->getComments($params);
        while ($rs->fetch()) {
            $items[] = [
                'type'    => 'comment',
                'id'      => $rs->intField('comment_id'),
                'post_id' => $rs->intField('post_id'),
                'dt'      => $rs->strField('comment_dt'),
            ];
        }

        usort($items, fn (array $a, array $b): int => strcmp($b['dt'], $a['dt']));

        return array_slice($items, 0, $limit);
    }

    /**
     * Update post update date on new comment.
     *
     * This moves post order to reflect forum style order on category page.
     * @see     FrontendBehaviors::templatePrepareParams()
     *
     * @param   array<int, int>     $comments
     * @param   array<int, int>     $posts
     */
    public static function coreBlogAfterTriggerComments(array $comments, array $posts): void
    {
        $rs = App::blog()->getPosts(['post_id' => $posts]);
        if (!$rs->isEmpty()) {
            // update discussion post date to follow last comments
            while ($rs->fetch()) {
                $cat_id = $rs->intField('cat_id');
                if (!self::isDiscussionCategory($cat_id)) {
                    continue;
                }

                $post_id  = $rs->intField('post_id');
                $timezone = App::blog()->settings()->get('system')->getStr('blog_timezone', false) ?: 'UTC';

                $cur = App::blog()->openPostCursor();
                $cur->setStrField('post_upddt', date('Y-m-d H:i:s', time() + Date::getTimeOffset($timezone)));

                $sql = new UpdateStatement();
                $sql->where('post_id = ' . $post_id);
                $sql->update($cur);
            }
        }
    }

    /**
     * Check partialy if post or comment can be editied from frontend.
     */
    public static function canEdit(): bool
    {
        return App::task()->checkContext('FRONTEND')            // only on frontend
            && App::url()->isType('post')                       // only on post page
            && My::settings()->getBool('canedit_post', false)   // only if edition is allowed
            && App::plugins()->moduleExists('commentsWikibar')                                // only if plugin commentsWikibar is installed
            && App::blog()->settings()->get('commentsWikibar')->getBool('active', false)    // and active
            && App::blog()->settings()->get('system')->getBool('markdown_comments', false); // only if markdown syntax is active
    }

    /**
     * Check if a post or a comment created at a given time can still be edited.
     *
     * The setting canedit_time is in minutes, 0 for no limit.
     */
    public static function isInEditTime(int $ts): bool
    {
        $canedit_time = My::settings()->getInt('canedit_time', false);

        return $canedit_time <= 0 || ($ts + $canedit_time * 60) > time();
    }

    /**
     * Check if post can be edited from frontend.
     */
    public static function canEditPost(MetaRecord $post): bool
    {
        if (self::canEdit()) {
            if (self::isInEditTime($post->getTS())) { // only on limited time
                $cat_id = $post->intField('cat_id');
                if (self::isDiscussionCategory($cat_id)) { // only on discussion
                    $post_id = $post->intField('post_id');
                    if (self::getPostResolver($post_id)->isEmpty()) { // only if not resolved
                        // only if admin or post author
                        if (App::auth()->check(App::auth()::PERMISSION_CONTENT_ADMIN, App::blog()->id())) {
                            return true;
                        }

                        $user_id = $post->strField('user_id');

                        return $user_id !== '' && App::auth()->userID() === $user_id;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Check if comment can be edited from frontend.
     *
     * Content admins can edit every comment, without time limit.
     * Other users can only edit, on limited time, the comments they created while logged in.
     */
    public static function canEditComment(MetaRecord $post, MetaRecord $comment): bool
    {
        $user_id = App::auth()->userID();
        $cat_id  = $post->intField('cat_id');
        $post_id = $post->intField('post_id');

        if (!self::canEdit()                                // only if edition is allowed
            || $user_id === ''                              // only for logged in users
            || !self::isDiscussionCategory($cat_id)         // only on discussion
            || !self::getPostResolver($post_id)->isEmpty()  // only if not resolved
        ) {
            return false;
        }

        // content admin, without time limit
        if (App::auth()->check(App::auth()::PERMISSION_CONTENT_ADMIN, App::blog()->id())) {
            return true;
        }

        // only on limited time
        if (!self::isInEditTime($comment->getTS())) {
            return false;
        }

        // only comment author
        return self::isCommentAuthor($post_id, $comment->intField('comment_id'), $user_id);
    }

    /**
     * Check if a user created a comment while logged in.
     *
     * @see     self::coreAfterCommentCreate()
     */
    public static function isCommentAuthor(int $post_id, int $comment_id, string $user_id): bool
    {
        if ($post_id === 0 || $comment_id === 0 || $user_id === '') {
            return false;
        }

        return App::meta()->getMetadata([
            'meta_type' => self::getCommentMetaType(),
            'post_id'   => $post_id,
            'meta_id'   => self::getCommentMetaId($comment_id, $user_id),
        ], true)->cardinal() > 0;
    }

    /**
     * Keep the logged in user who created a comment on a discussion.
     *
     * Comments have no meta, the author is stored as a post meta
     * with the value "<comment_id>:<user_id>".
     */
    public static function coreAfterCommentCreate(BlogInterface $blog, Cursor $cur): void
    {
        $post_id    = $cur->intField('post_id');
        $comment_id = $cur->intField('comment_id');
        if ($post_id === 0 || $comment_id === 0) {
            return;
        }

        $rs = App::blog()->getPosts(['post_id' => $post_id, 'no_content' => true, 'limit' => 1]);
        if ($rs->isEmpty() || !self::isDiscussionCategory($rs->intField('cat_id'))) {
            return;
        }

        // A comment ID is reused if the last comment was deleted: remove its old author
        $stale = [];
        $meta  = App::meta()->getMetadata(['meta_type' => self::getCommentMetaType(), 'post_id' => $post_id]);
        while ($meta->fetch()) {
            $meta_id = $meta->strField('meta_id');
            if (str_starts_with($meta_id, $comment_id . ':')) {
                $stale[] = $meta_id;
            }
        }
        foreach ($stale as $meta_id) {
            App::auth()->sudo(App::meta()->delPostMeta(...), $post_id, self::getCommentMetaType(), $meta_id);
        }

        // Only comments created from frontend by a logged in user
        $user_id = App::auth()->userID();
        if (App::task()->checkContext('FRONTEND') && $user_id !== '') {
            App::auth()->sudo(App::meta()->setPostMeta(...), $post_id, self::getCommentMetaType(), self::getCommentMetaId($comment_id, $user_id));
        }
    }

    /**
     * Get meta type of comments authors.
     */
    private static function getCommentMetaType(): string
    {
        return My::id() . 'comment';
    }

    /**
     * Get meta ID of a comment author.
     */
    private static function getCommentMetaId(int $comment_id, string $user_id): string
    {
        return $comment_id . ':' . $user_id;
    }

    /**
     * Check nonce from POST requests.
     */
    public static function checkForm(): void
    {
        $check = isset($_POST['discussion_check']) && is_string($check = $_POST['discussion_check']) ? $check : '-';
        if (!App::nonce()->checkNonce($check)) {
            throw new PreconditionException();
        }
    }

    /**
     * Check if user can resolve post.
     */
    public static function canResolvePost(MetaRecord $rs): bool
    {
        if (!$rs->isEmpty()) {
            $cat_id = $rs->intField('cat_id');
            if (self::isDiscussionCategory($cat_id)) { // only on discussion
                // only if admin or post author
                if (App::auth()->check(App::auth()::PERMISSION_CONTENT_ADMIN, App::blog()->id())) {
                    return true;
                }

                $user_id = $rs->strField('user_id');

                return $user_id !== '' && App::auth()->userID() === $user_id;
            }
        }

        return false;
    }

    /**
     * Set post resolver.
     */
    public static function setPostResolver(MetaRecord $rs, int $resolver_id): void
    {
        if (self::canResolvePost($rs)) {
            $post_id = $rs->intField('post_id');

            // mark post as resolved
            App::auth()->sudo(App::meta()->setPostMeta(...), $post_id, My::id() . 'post', (string) $resolver_id);

            // Close post comments
            $cur = App::blog()->openPostCursor();
            $cur->setIntField('post_open_comment', 0);
            $cur->update(
                'WHERE post_id = ' . $post_id . ' ' .
                "AND blog_id = '" . App::db()->con()->escapeStr(App::blog()->id()) . "' " .
                "AND user_id = '" . App::db()->con()->escapeStr(App::auth()->userID()) . "' "
            );
            App::blog()->triggerBlog();
        }
    }

    /**
     * Delete post resolver.
     */
    public static function delPostResolver(int $post_id): void
    {
        App::auth()->sudo(App::meta()->delPostMeta(...), $post_id, My::id() . 'post');
        App::blog()->triggerBlog();
    }

    /**
     * Get post resolver.
     */
    public static function getPostResolver(int $post_id): MetaRecord
    {
        if (!isset(self::$resolvers[$post_id])) {
            $posts = self::$resolvers;
            $meta  = App::meta()->getMetadata(['meta_type' => My::id() . 'post', 'post_id' => $post_id]);

            $posts[$post_id] = $meta->isEmpty() ?
                MetaRecord::newFromArray([]) :
                App::blog()->getComments(['post_id' => $post_id, 'comment_id' => $meta->strField('meta_id'), 'limit' => 1]);

            self::$resolvers = $posts;
        }

        return self::$resolvers[$post_id] ?? MetaRecord::newFromArray([]);
    }

    /**
     * Get post artifact.
     */
    public static function getPostArtifact(): string
    {
        $artifact = My::settings()->getStr('artifact', false);

        return empty($artifact) ? self::DEFAULT_ARTIFACT : $artifact;
    }

    /**
     * Get artifacts list.
     *
     * @return  array<int, string>
     */
    public static function getPostArtifacts(): array
    {
        return array_unique([
            self::getPostArtifact(),
            self::DEFAULT_ARTIFACT,
            "\u{2718}",
            "\u{25A0}",
            __('[Resolved]'),
        ]);
    }

    /**
     * Get artifacts combo.
     *
     * @return array<int, Option>
     */
    public static function getPostArtifactsCombo(): array
    {
        $options = [
            new Option(__('Do not use artifact'), ''),
        ];
        foreach (self::getPostArtifacts() as $artifact) {
            $options[] = new Option(
                Html::escapeHTML($artifact),
                Html::escapeHTML($artifact)
            );
        }

        return $options;
    }
}
