<?php namespace Indikator\News\Models;

use Model;
use BackendAuth;
use Carbon\Carbon;
use Cms\Classes\Page as CmsPage;
use October\Rain\Database\NestedTreeScope;
use Indikator\News\Models\Categories as NewsCategories;
use Indikator\News\Classes\CmsHelper;
use Db;
use App;
use Schema;
use Str;
use Url;

class Posts extends Model
{
    use \October\Rain\Database\Traits\Sluggable;
    use \October\Rain\Database\Traits\Validation;

    protected $table = 'indikator_news_posts';

    public $attributes = [
        'statistics' => 0
    ];

    public $rules = [
        'title'    => 'required',
        'slug'     => ['regex:/^[a-z0-9\/\:_\-\*\[\]\+\?\|]*$/i', 'unique:indikator_news_posts'],
        'status'   => 'required|between:1,3|numeric',
        'featured' => 'required|between:1,2|numeric'
    ];

    protected $slugs = [
        'slug' => 'title'
    ];

    public $translatable = [
        'title',
        ['slug', 'index' => true],
        'introductory',
        'content',
        'newsletter_content',
        'seo_desc',
        'seo_title',
        'seo_keywords'
    ];

    protected $dates = [
        'published_at',
        'last_send_at'
    ];

    public static $allowedSorting = [
        'title asc',
        'title desc',
        'created_at asc',
        'created_at desc',
        'updated_at asc',
        'updated_at desc',
        'published_at asc',
        'published_at desc'
    ];

    public $belongsTo = [
        'user' => ['Backend\Models\User']
    ];

    public $hasMany = [
        'logs' => [
            'Indikator\News\Models\Logs',
            'key' => 'news_id'
        ],
        'logs_queued_count' => [
            'Indikator\News\Models\Logs',
            'key'   => 'news_id',
            'scope' => 'isQueued',
            'count' => true
        ],
        'logs_send_count' => [
            'Indikator\News\Models\Logs',
            'key'   => 'news_id',
            'scope' => 'isSend',
            'count' => true
        ],
        'logs_viewed_count' => [
            'Indikator\News\Models\Logs',
            'key'   => 'news_id',
            'scope' => 'isViewed',
            'count' => true
        ],
        'logs_clicked_count' => [
            'Indikator\News\Models\Logs',
            'key'   => 'news_id',
            'scope' => 'isClicked',
            'count' => true
        ],
        'logs_failed_count' => [
            'Indikator\News\Models\Logs',
            'key'   => 'news_id',
            'scope' => 'isFailed',
            'count' => true
        ]
    ];

    public $belongsToMany = [
        'categories' => [
            'Indikator\News\Models\Categories',
            'table'    => 'indikator_news_posts_categories',
            'scope'    => 'IsActive',
            'key'      => 'post_id',
            'otherKey' => 'category_id',
            'order'    => 'name'
        ],
        'all_categories' => [
            'Indikator\News\Models\Categories',
            'table'    => 'indikator_news_posts_categories',
            'key'      => 'post_id',
            'otherKey' => 'category_id',
            'order'    => 'name'
        ],
    ];

    public $preview = null;

    public $implement;

    public static function boot()
    {
        parent::boot();
        
        static::extend(function($model) {
            $model->implement = [CmsHelper::getTranslateBehavior('@')];
        });
    }

    public function getSendAttribute()
    {
        return $this->last_send_at != null;
    }

    /**
     * List of administrators
     */
    public function getUserIdOptions($value = null, $formData = null)
    {
        $result = [0 => 'indikator.news::lang.form.select_user'];
        $users = \Backend\Models\User::orderBy('login', 'asc')->get();

        foreach ($users as $user) {
            $name = trim($user->first_name.' '.$user->last_name);
            $name = ($name != '') ? ' ('.$name.')' : '';
            $result[$user->id] = $user->login.$name;
        }

        return $result;
    }

    public function filterCategory()
    {
        return NewsCategories::where('status', 1)
            ->orderBy('name', 'asc')
            ->pluck('name', 'id')
            ->toArray();
    }

    /**
     * Check value of some fields
     */
    public function beforeSave()
    {
        if (!isset($this->slug) || empty($this->slug)) {
            $this->slug = Str::slug($this->title);
        }

        if (!isset($this->user_id) || empty($this->user_id)) {
            $this->user_id = 0;
        }

        if ($this->status == 1 && empty($this->published_at)) {
            $this->published_at = Carbon::now();
        }
    }

    /**
     * Keep the original send and last_send_at attribute because they are read only
     */
    public function beforeUpdate()
    {
        if (($lastSend = $this->getOriginal('last_send_at')) != null) {
            $this->last_send_at = $lastSend;
        }
    }

    public function scopeInCategory($query, $categoryId) {
        $query->whereHas('categories', function($query) use ($categoryId) {
            if (is_array($categoryId)) {
                $query->whereIn('id', $categoryId);
            }
            else {
                $query->whereId($categoryId);
            }
        });
    }

    // Next and previous post

    /**
     * Apply a constraint to the query to find the nearest sibling
     *
     * @param       $query
     * @param array $options
     */
    public function scopeApplySibling($query, $options = [])
    {
        // Backwards compatibility
        if (!is_array($options)) {
            $options = ['direction' => $options];
        }

        extract(array_merge([
            'direction' => 'next',
            'attribute' => 'published_at'
        ], $options));

        $isPrevious = in_array($direction, ['previous', -1]);
        $directionOrder = $isPrevious ? 'desc' : 'asc';
        $directionOperator = $isPrevious ? '<' : '>';

        $query
            ->where('id', '<>', $this->id)
            ->where($attribute, $directionOperator, $this->$attribute)
            ->orderBy($attribute, $directionOrder);

        if ($categoryId !== null) {
            $query->inCategory($categoryId);
        }

        return $query;
    }

    /**
     * Returns the next post, if available.
     *
     * @param int $categoryId returns the next post in this category.
     * @param array $options options 
     * @return self
     */
    public function next($categoryId = null, $options = [])
    {
        // A post without a published_at value has no meaningful "next" sibling.
        // Building the comparison anyway would produce a "where published_at > null"
        // clause and throw "Illegal operator and value combination." This happens
        // when a logged-in backend user previews a draft/unpublished post on the
        // front end, where isPublished() does not require a published_at value.
        if (empty($this->published_at)) {
            return null;
        }

        return self::isPublished()
            ->applySibling(['categoryId' => $categoryId])
            ->listFrontEnd($options)
            ->first();
    }
    
    /**
     * Returns the previous post, if available.
     *
     * @param int $categoryId returns the previous post in this category.
     * @param array $options options
     * @return self
     */
    public function prev($categoryId = null, $options = [])
    {
        // See next(): without a published_at value there is no sibling to compare
        // against, and the null comparison would throw an SQL/operator error.
        if (empty($this->published_at)) {
            return null;
        }

        return self::isPublished()
            ->applySibling(['categoryId' => $categoryId, 'direction' => 'previous'])
            ->listFrontEnd($options)
            ->first();
    }

    public function scopeListFrontEnd($query, $options)
    {
        extract(array_merge([
            'page'     => 1,
            'perPage'  => 10,
            'pageName' => 'page',
            'sort'     => 'created_at',
            'search'   => '',
            'status'   => 1,
            'featured' => 0,
            'isTrans'  => false,
            'category' => null
        ], $options));

        $searchableFields = [
            'title',
            'slug',
            'introductory',
            'content'
        ];

        if ($status) {
            $query->isPublished();
        }

        if ($featured != 0) {
            $query->isFeatured($featured);
        }

        if (!is_array($sort)) {
            $sort = [$sort];
        }

        foreach ($sort as $_sort) {
            if (in_array($_sort, self::$allowedSorting)) {
                $parts = explode(' ', $_sort);

                if (count($parts) < 2) {
                    array_push($parts, 'desc');
                }

                list($sortField, $sortDirection) = $parts;

                $query->orderBy($sortField, $sortDirection);
            }
        }

        /*
         * Category filter
         */
        if ($category !== null) {
            $query->inCategory($category);
        }

        $search = trim($search);

        if (strlen($search)) {
            $query->searchWhere($search, $searchableFields);
        }

        if ($isTrans) {
            $translatedIds = $this->getTranslatedPostIds();

            if ($translatedIds !== null) {
                $query->whereIn('id', $translatedIds);
            }
        }

        return $query->paginate($perPage, ['*'], $pageName, $page);
    }

    /**
     * Returns the IDs of posts that have a (non-empty) title translation in the
     * current locale, so a list can be limited to translated posts.
     *
     * Returns null when no filtering should be applied: the current locale is
     * the default one, no translate plugin is installed, or its tables are
     * missing. The Post component always requests translated filtering (for the
     * prev/next navigation), so this must not assume the translate tables exist,
     * otherwise it throws "Base table or view not found" on sites without a
     * translate plugin. Supports both RainLab.Translate and Winter.Translate.
     *
     * @return \Illuminate\Support\Collection|null
     */
    protected function getTranslatedPostIds()
    {
        if (!CmsHelper::hasTranslate()) {
            return null;
        }

        // Resolve the translate tables for whichever plugin is installed, and
        // only when they actually exist in the database.
        $prefix = null;
        foreach (['rainlab_translate_', 'winter_translate_'] as $candidate) {
            if (Schema::hasTable($candidate.'locales') && Schema::hasTable($candidate.'attributes')) {
                $prefix = $candidate;
                break;
            }
        }

        if ($prefix === null) {
            return null;
        }

        $currentLocale = App::getLocale();
        $defaultLocale = Db::table($prefix.'locales')->where('is_default', 1)->value('code');

        if ($currentLocale == $defaultLocale) {
            return null;
        }

        return Db::table($prefix.'attributes')
            ->where('model_type', self::class)
            ->where('locale', $currentLocale)
            ->where('attribute_data', 'not like', '%"title":""%')
            ->pluck('model_id');
    }

    public function scopeIsPublished($query)
    {
        if (BackendAuth::check()) {
            $status = Settings::get('show_posts', false);

            if (!$status) {
                $status = [1, 3];
            }

            return $query->whereIn('status', $status);
        }

        return $query
            ->where('status', 1)
            ->whereNotNull('published_at')
            ->where('published_at', '<', Carbon::now())
        ;
    }

    /**
     * Allows filtering for specifc categories.
     * @param  \Illuminate\Database\Query\Builder  $query  QueryBuilder
     * @param  array $categories List of category ids
     * @return \Illuminate\Database\Query\Builder          ryBuilder
     */
    public function scopeFilterCategories($query, $categories)
    {
        return $query->whereHas('categories', function($q) use ($categories) {
            $q->withoutGlobalScope(NestedTreeScope::class)->whereIn('id', $categories);
        });
    }

    public function scopeIsFeatured($query, $value = 1)
    {
        return $query->where('featured', $value);
    }

    public function duplicate($post)
    {
        $clone = new Posts();
        $clone->title = \Lang::get('indikator.news::lang.form.clone_of').' '.$post->title;
        $clone->slug = $post->slug.'-'.now()->format('Y-m-d-h-i-s');
        $clone->status = 3;
        $clone->introductory = $post->introductory;
        $clone->content = $post->content;
        $clone->image = $post->image;
        $clone->featured = $post->featured;
        $clone->enable_newsletter_content = $post->enable_newsletter_content;
        $clone->newsletter_content = $post->newsletter_content;

        $clone->seo_desc = $post->seo_desc;     
        $clone->seo_title = $post->seo_title;
        $clone->seo_keywords = $post->seo_keywords;
        $clone->seo_image = $post->seo_image;
        $clone->save();

        $clone->categories()->attach($post->categories()->pluck('id')->all());
        \Event::fire('indikator.news.posts.duplicate', [&$clone, $post]);

        return $clone;
    }

    public static function getMenuTypeInfo($type)
    {
        if ($type == 'post-page') {
            $references = [];
            $items = self::orderBy('title')->get()->all();

            foreach ($items as $item) {
                $references[$item->id] = $item->title;
            }

            $result = [
                'references'   => $references,
                'nesting'      => false,
                'dynamicItems' => false
            ];
        }

        else if ($type == 'post-list') {
            $result = [
                'dynamicItems' => true
            ];
        }

        if ($result) {
            $pages = CmsPage::sortBy('baseFileName')->all();
            $result['cmsPages'] = $pages;
        }

        return $result;
    }

    public static function resolveMenuItem($item, $url, $theme)
    {
        if ($item->type == 'post-page') {
            if (!$item->reference || !$item->cmsPage) {
                return;
            }

            $element = self::find($item->reference);
            if (!$element) {
                return;
            }

            $pageUrl = self::getItemUrl($item->cmsPage, $element, $theme);
            if (!$pageUrl) {
                return;
            }

            $pageUrl = Url::to($pageUrl);
            $result = [];
            $result['url'] = $pageUrl;
            $result['isActive'] = $pageUrl == $url;
            $result['mtime'] = $element->updated_at;
        }

        else if ($item->type == 'post-list') {
            $result = [
                'items' => []
            ];

            $elements = self::where('status', 1)->where('published_at', '<', date('Y-m-d H:i:s'))->orderBy('title')->get()->all();
            foreach ($elements as $element) {
                $listItem = [
                    'title' => $element->title,
                    'url'   => Url::to(self::getItemUrl($item->cmsPage, $element, $theme)),
                    'mtime' => $element->updated_at
                ];

                $listItem['isActive'] = $listItem['url'] == $url;
                $result['items'][] = $listItem;
            }
        }

        return $result;
    }

    protected static function getItemUrl($pageCode, $item, $theme)
    {
        $page = CmsPage::loadCached($theme, $pageCode);
        if (!$page) {
            return;
        }

        $properties = $page->getComponentProperties('newsPost');
        if (!array_key_exists('slug', $properties) || !preg_match('/^\{\{([^\}]+)\}\}$/', $properties['slug'], $matches)) {
            return;
        }

        $paramName = substr(trim($matches[1]), 1);

        return CmsPage::url($page->getBaseFileName(), [$paramName => $item->slug]);
    }

    /**
     * Sets the "url" attribute with a URL to this object
     * @param string $pageName
     * @param Cms\Classes\Controller $controller
     */
    public function setUrl($pageName, $controller, $category = null)
    {
        $params = [
            'id'   => $this->id,
            'slug' => $this->slug
        ];

        if ($category) {
            $params['category'] =$category->slug;
        }

        // Expose published year, month and day as URL parameters
        if ($this->published) {
            $params['year']  = $this->published_at->format('Y');
            $params['month'] = $this->published_at->format('m');
            $params['day']   = $this->published_at->format('d');
        }

        return $this->url = $controller->pageUrl($pageName, $params);
    }
}
