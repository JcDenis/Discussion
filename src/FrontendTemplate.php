<?php

declare(strict_types=1);

namespace Dotclear\Plugin\Discussion;

use ArrayObject;
use Dotclear\App;
use Dotclear\Database\MetaRecord;
use Dotclear\Helper\Html\Form\Form;
use Dotclear\Helper\Html\Form\Link;
use Dotclear\Helper\Html\Form\Para;
use Dotclear\Helper\Html\Html;

/**
 * @brief       FrontendSession module template specifics.
 * @ingroup     FrontendSession
 *
 * @author      Jean-Christian Paul Denis
 * @copyright   AGPL-3.0
 */
class FrontendTemplate
{
    /**
     * Generic filter helper.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    private static function filter(ArrayObject $attr, string $res): string
    {
        return '<?php echo ' . sprintf(App::frontend()->template()->getFilters($attr), $res) . '; ?>';
    }

    /**
     * Check conditions.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionIf(ArrayObject $attr, string $content): string
    {
        $if   = [];
        $sign = fn ($a): string => (bool) $a ? '' : '!';

        $operator = isset($attr['operator']) && is_string($operator = $attr['operator']) ? App::frontend()->template()::getOperator($operator) : '&&';

        // success message
        if (isset($attr['success'])) {
            $if[] = $sign($attr['success']) . "(App::frontend()->context()->discussion_success != '')";
        }

        if (isset($attr['published'])) {
            $if[] = $sign($attr['published']) . My::class . "::settings()->getBool('publish_post', false)";
        }

        if (isset($attr['has_root_cat'])) {
            $if[] = $sign($attr['has_root_cat']) . '(' . My::class . "::settings()->getStr('root_cat') !== '')";
        }

        if (isset($attr['preview'])) {
            $if[] = $sign($attr['preview']) . "(App::frontend()->context()->post_preview !== null && App::frontend()->context()->post_preview['preview'])";
        }

        return $if === [] ?
            $content :
            '<?php if(' . implode(' ' . $operator . ' ', $if) . ') : ?>' . $content . '<?php endif; ?>';
    }

    /**
     * Get form nonce.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionFormNonce(ArrayObject $attr): string
    {
        return self::filter($attr, 'App::nonce()->getNonce()');
    }

    /**
     * Get form URL.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionFormURL(ArrayObject $attr): string
    {
        $page = '';
        if (isset($attr['page']) && is_string($attr['page']) && in_array($attr['page'], ['list', 'create'], true)) {
            $page = $attr['page'];
            unset($attr['page']);
        }

        return self::filter($attr, 'App::blog()->url() . App::url()->getURLFor("' . My::id() . '", "' . $page . '")');
    }

    /**
     * Get form success message.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionFormSuccess(ArrayObject $attr): string
    {
        return self::filter($attr, "App::frontend()->context()->discussion_success ?: ''");
    }

    /**
     * Check preview conditions.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionPreviewIf(ArrayObject $attr, string $content): string
    {
        return '<?php if(App::frontend()->context()->post_preview !== null && App::frontend()->context()->post_preview[\'preview\']) : ?>' .
            $content .
            '<?php endif; ?>';
    }

    /**
     * Get form post title preview.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionPreviewPostTitle(ArrayObject $attr): string
    {
        return self::filter($attr, 'App::frontend()->context()->post_preview[\'title\']');
    }

    /**
     * Get form post content preview.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionPreviewPostContent(ArrayObject $attr): string
    {
        return self::filter($attr, 'App::frontend()->context()->post_preview[\'content\']');
    }

    /**
     * Get form post title.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionPostTitle(ArrayObject $attr): string
    {
        return self::filter($attr, '$_POST[\'discussion_title\'] ?? \'\'');
    }

    /**
     * Get form post content.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionPostContent(ArrayObject $attr): string
    {
        return self::filter($attr, '$_POST[\'discussion_content\'] ?? \'\'');
    }

    /**
     * Get form categories select options.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionCategoriesCombo(ArrayObject $attr): string
    {
        return self::filter(
            $attr,
            '(new Dotclear\Helper\Html\Form\Select(\'discussion_category\'))' .
            '->items(' . Core::class . '::getCategoriesCombo())' .
            '->default((string) (int) ($_POST[\'discussion_category\'] ?? (App::frontend()->context()->categories?->strField(\'cat_id\') ?: \'\')))' .
            '->render()'
        );
    }

    /**
     * Get discussions categories.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionCategories(ArrayObject $attr, string $content): string
    {
        return '<?php App::frontend()->context()->categories = ' . Core::class . '::getCategories();' .
            'while (App::frontend()->context()->categories->fetch()) : ?>' .
            $content .
            '<?php endwhile; App::frontend()->context()->pop("categories"); ?>';
    }

    /**
     * Get discussions categories page title.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionCategoriesTitle(ArrayObject $attr): string
    {
        return self::filter($attr, Core::class . '::getRootCategoryTitle()');
    }

    /**
     * Get discussions categories page description.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionCategoriesDescription(ArrayObject $attr): string
    {
        return self::filter($attr, Core::class . '::getRootCategoryDescription()');
    }

    /**
     * Get the PHP code of the category used by statistics.
     *
     * Current category (in a categories loop or on a category page) and its children,
     * or the whole discussions with attribute root="1".
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    private static function statsCategory(ArrayObject $attr): string
    {
        return isset($attr['root']) && (bool) $attr['root'] ?
            'null' :
            'App::frontend()->context()->categories?->field(\'cat_id\')';
    }

    /**
     * Get number of discussions.
     *
     * attributes:
     *
     *      - root            (1|0)   Count all discussions, not only the current category (and its children)
     *      - count_only      (1|0)   Display only counter value (default to 1)
     *      - none, one, more         Texts of the counter (with %d)
     *      - any filters             See self::getFilters()
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionEntriesCount(ArrayObject $attr): string
    {
        return App::frontend()->template()->displayCounter(
            sprintf(App::frontend()->template()->getFilters($attr), Core::class . '::countEntries(' . self::statsCategory($attr) . ')'),
            [
                'none' => 'no discussions',
                'one'  => 'one discussion',
                'more' => '%d discussions',
            ],
            $attr,
            true
        );
    }

    /**
     * Get number of discussions comments.
     *
     * attributes:
     *
     *      - root            (1|0)   Count all comments, not only the current category (and its children)
     *      - count_only      (1|0)   Display only counter value (default to 1)
     *      - none, one, more         Texts of the counter (with %d)
     *      - any filters             See self::getFilters()
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionCommentsCount(ArrayObject $attr): string
    {
        return App::frontend()->template()->displayCounter(
            sprintf(App::frontend()->template()->getFilters($attr), Core::class . '::countComments(' . self::statsCategory($attr) . ')'),
            [
                'none' => 'no comments',
                'one'  => 'one comment',
                'more' => '%d comments',
            ],
            $attr,
            true
        );
    }

    /**
     * Get number of users allowed to discuss on the blog.
     *
     * attributes:
     *
     *      - count_only      (1|0)   Display only counter value (default to 1)
     *      - none, one, more         Texts of the counter (with %d)
     *      - any filters             See self::getFilters()
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionUsersCount(ArrayObject $attr): string
    {
        return App::frontend()->template()->displayCounter(
            sprintf(App::frontend()->template()->getFilters($attr), Core::class . '::countUsers()'),
            [
                'none' => 'no members',
                'one'  => 'one member',
                'more' => '%d members',
            ],
            $attr,
            true
        );
    }

    /**
     * Get discussions categories comments.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionCategoryComments(ArrayObject $attr, string $content): string
    {
        $p = '$params = ' . Core::class . '::getCommentsParams((int) App::frontend()->context()->categories->cat_id);' .
            '$params[\'order\'] = \'comment_dt desc\';';

        $lastn = isset($attr['lastn']) && is_numeric($lastn = $attr['lastn']) ? (int) $lastn : 0;
        if ($lastn > 0) {
            $p .= '$params[\'limit\'] = ' . $lastn . ';';
        }

        $no_content = isset($attr['no_content']) && is_numeric($no_content = $attr['no_content']) ? (int) $no_content : 0;
        if ($no_content === 1) {
            $p .= '$params[\'no_content\'] = true;';
        }

        return
            '<?php ' . $p .
            'App::frontend()->context()->comments_params = $params;' .
            'App::frontend()->context()->comments = App::blog()->getComments($params); unset($params);' .
            'while (App::frontend()->context()->comments->fetch()) : ' .
            'App::frontend()->context()->posts = App::blog()->getPosts([\'post_id\' => App::frontend()->context()->comments->post_id]);' .
            ' ?>' .
            $content .
            '<?php endwhile; App::frontend()->context()->pop("comments"); App::frontend()->context()->pop("posts"); ?>';
    }

    /**
     * Loop on discussions feed items (posts and comments).
     *
     * attributes:
     *
     *      - lastn     Number of items (default to blog setting of posts per feed)
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionFeedItems(ArrayObject $attr, string $content): string
    {
        $lastn = isset($attr['lastn']) && is_numeric($lastn = $attr['lastn']) ? (int) $lastn : 0;
        $limit = $lastn > 0 ? (string) $lastn : 'App::blog()->settings()->get(\'system\')->getInt(\'nb_post_per_feed\')';

        return
            '<?php foreach (' . Core::class . '::getFeedItems(' . $limit . ') as $discussion_feed_item) : ' .
            'App::frontend()->context()->discussion_feed_type = $discussion_feed_item[\'type\'];' .
            'App::frontend()->context()->posts = App::blog()->getPosts([\'post_id\' => $discussion_feed_item[\'post_id\']]);' .
            'if ($discussion_feed_item[\'type\'] === \'comment\') { App::frontend()->context()->comments = App::blog()->getComments([\'comment_id\' => $discussion_feed_item[\'id\']]); }' .
            'if (!App::frontend()->context()->posts->isEmpty()) : ?>' .
            $content .
            '<?php endif;' .
            'if ($discussion_feed_item[\'type\'] === \'comment\') { App::frontend()->context()->pop(\'comments\'); }' .
            'App::frontend()->context()->pop(\'posts\'); App::frontend()->context()->pop(\'discussion_feed_type\');' .
            'endforeach; unset($discussion_feed_item); ?>';
    }

    /**
     * Check current discussions feed item type.
     *
     * attributes:
     *
     *      - type      post or comment
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionFeedItemIf(ArrayObject $attr, string $content): string
    {
        $type = isset($attr['type']) && $attr['type'] === 'comment' ? 'comment' : 'post';

        return '<?php if (App::frontend()->context()->discussion_feed_type === \'' . $type . '\') : ?>' . $content . '<?php endif; ?>';
    }

    /**
     * Get discussions feed URL.
     *
     * attributes:
     *
     *      - type      atom or rss2 (default to atom)
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionFeedURL(ArrayObject $attr): string
    {
        $type = isset($attr['type']) && $attr['type'] === 'rss2' ? 'rss2' : 'atom';

        return self::filter($attr, 'App::blog()->url() . App::url()->getURLFor("' . My::id() . '", "feed/' . $type . '")');
    }

    /**
     * Overload Category description on category page.
     *
     * attributes:
     *
     *      - any filters     See self::getFilters()
     *
     * @param      ArrayObject<string, mixed>    $attr     The attributes
     */
    public static function CategoryDescription(ArrayObject $attr): string
    {
        return self::filter($attr, 'App::frontend()->context()->categories->cat_desc') .
            self::filter($attr, self::class . '::newDiscussionButton()');
    }

    /**
     * Check user discussions conditions.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionEntriesIf(ArrayObject $attr, string $content): string
    {
        $if   = [];
        $sign = fn ($a): string => (bool) $a ? '!' : '';

        $operator = isset($attr['operator']) && is_string($operator = $attr['operator']) ? App::frontend()->template()::getOperator($operator) : '&&';

        if (isset($attr['has_discussion'])) {
            $if[] = $sign($attr['has_discussion']) . Core::class . '::getUserPosts()->isEmpty()';
        }

        return $if === [] ?
            $content :
            '<?php if(' . implode(' ' . $operator . ' ', $if) . ') : ?>' . $content . '<?php endif; ?>';
    }

    /**
     * Get discussions user posts.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionEntries(ArrayObject $attr, string $content): string
    {
        $params = 'if (App::frontend()->getPageNumber() === 0) { App::frontend()->setPageNumber(1); }' . "\n";
        $params .= "if (!isset(\$params) || !isset(\$params['sql'])) { \$params['sql'] = ''; }\n";
        $params .= "\$params['limit'] = App::frontend()->context()->nb_entry_per_page;\n";
        $params .= "\$params['limit'] = [(App::frontend()->getPageNumber() - 1) * \$params['limit'],\$params['limit']];\n";

        $no_content = isset($attr['no_content']) && is_numeric($no_content = $attr['no_content']) ? (int) $no_content : 0;
        if ($no_content === 1) {
            $params .= "\$params['no_content'] = true;\n";
        }

        return "<?php\n" .
            $params .
            'App::frontend()->context()->post_params = $params;' . "\n" .
            'App::frontend()->context()->posts = ' . Core::class . '::getUserPosts($params); unset($params);' . "\n" .
            'while (App::frontend()->context()->posts->fetch()) : ?>' .
            $content .
            '<?php endwhile; App::frontend()->context()->pop("posts"); ?>';
    }

    /**
     * Special pagination for user posts.
     *
     * @param   ArrayObject<string, mixed>  $attr       The attributes
     */
    public static function DiscussionEntriesPagination(ArrayObject $attr, string $content): string
    {
        $params = "<?php\n" .
            '$params = App::frontend()->context()->post_params;' . "\n" .
            'App::frontend()->context()->pagination = ' . Core::class . '::getUserPosts($params,true); unset($params);' . "\n" .
            "?>\n";

        $no_context = isset($attr['no_context']) && is_numeric($no_context = $attr['no_context']) ? (int) $no_context : 0;
        if ($no_context === 1) {
            return $params . $content;
        }

        return $params . '<?php if (App::frontend()->context()->pagination->cardinal() > App::frontend()->context()->posts->count()) : ?>' . $content . '<?php endif; ?>';
    }

    public static function newDiscussionButton(): string
    {
        if (App::url()->isType('category')
            && App::frontend()->context()->categories instanceof MetaRecord
            && App::auth()->check(My::id(), App::blog()->id())
        ) {
            $cat_id = App::frontend()->context()->categories->intField('cat_id');
            if (Core::isDiscussionCategory($cat_id)) {
                return (new Para())
                    ->items([
                        (new Link())
                            ->class('button')
                            ->href(App::blog()->url() . App::url()->getURLFor(My::id(), 'create') . '/category/' . $cat_id)
                            ->title(Html::escapeHTML(__('Create a new discussion')))
                            ->text(__('New discussion')),
                    ])
                    ->render();
            }
        }

        return '';
    }
}
