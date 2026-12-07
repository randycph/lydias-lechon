<?php

namespace App\Http\Controllers\Product;

use App\Services\AuditTrail;

use App\Models\Permission;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;
use App\Helpers\ListingHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use App\Models\ProductCategory;
use App\Models\Page;

class ProductCategoryController extends Controller
{
    private $searchFields = ['name'];

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */

    public function __construct()
    {
        Permission::module_init($this, 'product_category');
    }

    public function index()
    {
        $listing = new ListingHelper();

        $categories = $listing->simple_search(ProductCategory::class, $this->searchFields);

        // Simple search init data
        $filter = $listing->get_filter($this->searchFields);
        $searchType = 'simple_search';

        return view('admin.products.category_index',compact('categories', 'filter', 'searchType'));

    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $productCategories = ProductCategory::all();

        return view('admin.products.category_create', compact('productCategories'));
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
                'name' => 'required',
                'description' => 'max:1000'
            ])->validate();

        $slug = Page::convert_to_slug($request->name);

        ProductCategory::create([
            'parent_id' => $request->parent_page,
            'name' => $request->name,
            'slug' => $slug,
            'description' => $request->description,
            'status' => (isset($request->visibility) ? 'PUBLISHED' : 'PRIVATE'),
            'created_by' => Auth::id(),
            'created_at' => Carbon::now()
        ]);

        return redirect()->route('product-categories.index')->with('success', __('standard.products.category.create_category_success'));
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $category = ProductCategory::findOrFail($id);

        $productCategories = ProductCategory::all();

        return view('admin.products.category_edit',compact('category', 'productCategories'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        Validator::make($request->all(), [
            'name' => 'required',
            'description' => 'required|min:3|max:1000',
            'image' => 'image|mimes:jpeg,png,jpg,gif,svg|max:10240', 
        ])->validate();

        $productCategory = ProductCategory::findOrFail($id);

        if($productCategory->name == $request->name){
            $slug = $productCategory->slug;
        }
        else{
            $slug = Page::convert_to_slug($request->name);
        }

        if($request->hasFile('image')){
            $image = $request->file('image');
            $imageName = time().'.'.$image->getClientOriginalExtension();

            if (!file_exists(public_path('/images/category'))) {
                mkdir(public_path('/images/category'), 0777, true);
            }
            $destinationPath = public_path('/images/category');
            $image->move($destinationPath, $imageName);
            $productCategory->update(['image' => $imageName]);
        }

        $productCategory->update([
            'name' => $request->name,
            'parent_id' => $request->parent_page,
            'slug' => $slug,
            'status' => (isset($request->visibility) ? 'PUBLISHED' : 'PRIVATE'),
            'description' => $request->description,
            'created_by' => auth()->user()->id
        ]);

        return redirect()->route('product-categories.index')->with('success', __('standard.products.category.update_success'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }

    public function restore($category){
        ProductCategory::withTrashed()->find($category)->update(['created_by' => Auth::id() ]);
        app(AuditTrail::class)->restoreWhere(ProductCategory::whereId($category));

        return back()->with('success', __('standard.products.category.restore_category_success'));
    }

    public function get_slug(Request $request)
    {
        return Page::convert_to_slug($request->url, $request->parentPage);
    }

    public function single_delete(Request $request)
    {
        $category = ProductCategory::findOrFail($request->categories);
        $category->update([ 'created_by' => Auth::id() ]);
        $category->delete();

        return back()->with('success', __('standard.products.category.single_delete_success'));

    }

    public function multiple_delete(Request $request)
    {
        $categories = explode("|",$request->categories);

        foreach($categories as $category){
            app(AuditTrail::class)->updateWhere(ProductCategory::whereId($category), ['created_by' => Auth::id() ]);
            app(AuditTrail::class)->deleteWhere(ProductCategory::whereId($category));
        }

        return back()->with('success', __('standard.products.category.multiple_delete_success'));
    }

    public function update_status($id,$status)
    {
        app(AuditTrail::class)->updateWhere(ProductCategory::where('id',$id), [
            'status' => $status,
            'created_by' => Auth::id()
        ]);

        return back()->with('success', __('standard.products.category.category_update_success', ['STATUS' => $status]));
    }

    public function multiple_change_status(Request $request)
    {
        $categories = explode("|", $request->categories);

        foreach ($categories as $category) {
            $publish = app(AuditTrail::class)->updateWhere(ProductCategory::where('status', '!=', $request->status)->whereId($category), [
                'status'  => $request->status,
                'created_by' => Auth::id()
            ]);
        }

        return back()->with('success',  __('standard.products.category.category_update_success', ['STATUS' => $request->status]));
    }
}
