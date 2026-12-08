<?php

namespace App\Http\Controllers\News;

use App\Services\AuditTrail;

use App\Helpers\ListingHelper;
use App\Helpers\ModelHelper;
use App\Http\Controllers\Controller;
use App\Models\ArticleCategory;
use App\Models\Permission;
use Illuminate\Http\Request;
use App\Http\Requests\ArticleCategoryRequest;
use App\Models\Page;
use Illuminate\Support\Facades\Validator;

class ArticleCategoryController extends Controller
{
    private $searchFields = ['name'];

    public function __construct()
    {
        Permission::module_init($this, 'news_category');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */

    public function index() {
        $listing = new ListingHelper();

        $categories = $listing->simple_search(ArticleCategory::class, $this->searchFields);

        // Simple search init data
        $filter = $listing->get_filter($this->searchFields);

        $searchType = 'simple_search';

        return view('admin.maintenance.article.index',compact('categories','filter', 'searchType'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('admin.maintenance.article.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        Validator::make($request->all(), [
            'category_name' => 'required|unique:article_categories,name',
            'image' => 'image|max:10240|nullable', 
        ])->validate();

        $category = ArticleCategory::create([
            'name' => $request->category_name,
            'slug' => Page::convert_to_slug($request->category_name),
            'user_id'  => auth()->id()
        ]);
        

        if($request->hasFile('image')){
            $image = $request->file('image');
            $imageName = time().'.'.$image->getClientOriginalExtension();

            if (!file_exists(public_path('/images/news'))) {
                mkdir(public_path('/images/news'), 0777, true);
            }
            $destinationPath = public_path('/images/news');
            $image->move($destinationPath, $imageName);
            $category->update(['image' => $imageName]);
        }

        return redirect()->route('news-categories.index')->with('success', __('standard.news.category.create_success'));
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\ArticleCategory  $articleCategory
     * @return \Illuminate\Http\Response
     */
    public function show(ArticleCategory $articleCategory)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param ArticleCategory $articleCategory
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $articleCategory = ArticleCategory::findOrFail($id);

        return view('admin.maintenance.article.edit',compact('articleCategory'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\ArticleCategory  $articleCategory
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $articleCategory = ArticleCategory::findOrFail($id);

        Validator::make($request->all(), [
            'category_name' => 'required|unique:article_categories,name,'.$articleCategory->id,
            'image' => 'image|max:10240|nullable',
        ])->validate();

        if($articleCategory->name == $request->category_name){
            $slug = $articleCategory->slug;
        }
        else{
            $slug = Page::convert_to_slug($request->category_name);
        }

        if($request->hasFile('image')){
            $image = $request->file('image');
            $imageName = time().'.'.$image->getClientOriginalExtension();

            if (!file_exists(public_path('/images/news'))) {
                mkdir(public_path('/images/news'), 0777, true);
            }
            $destinationPath = public_path('/images/news');
            $image->move($destinationPath, $imageName);
            $articleCategory->update(['image' => $imageName]);
        }

        $articleCategory->update([
            'name' => $request->category_name,
            'slug' => $slug,
            'user_id' => auth()->user()->id
        ]);

        return redirect()->route('news-categories.index')->with('success', __('standard.news.category.update_success'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param \App\Models\ArticleCategory $articleCategory
     * @return \Illuminate\Http\Response
     * @throws \Exception
     */
    public function destroy(Request $request)
    {
        $articleCategory = ArticleCategory::findOrFail($request->id);
        $articleCategory->update([ 'user_id' => auth()->id() ]);
        $articleCategory->delete();

        return back()->with('success', __('standard.news.category.delete_success'));
    }

    public function delete(Request $request)
    {
        //logger($request);
        $pages = explode("|",$request->pages);

        foreach($pages as $page){
            app(AuditTrail::class)->updateWhere(ArticleCategory::whereId($page), ['user_id' => auth()->user()->id ]);
            app(AuditTrail::class)->deleteWhere(ArticleCategory::whereId($page));
        }

        return back()->with('success', __('standard.news.category.delete_success'));
    }

    public function restore($id){
        ArticleCategory::withTrashed()->find($id)->update(['user_id' => auth()->user()->id ]);
        app(AuditTrail::class)->restoreWhere(ArticleCategory::whereId($id));

        return back()->with('success', __('standard.news.category.restore_success'));

    }

    public function get_slug(Request $request)
    {
        return ModelHelper::convert_to_slug(ArticleCategory::class, $request->url);
    }
}
