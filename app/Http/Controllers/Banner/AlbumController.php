<?php

namespace App\Http\Controllers\Banner;

use App\Services\AuditTrail;

use App\Helpers\ListingHelper;
use App\Http\Controllers\Controller;
use App\Models\Album;
use App\Models\Banner;
use App\Models\Option;
use App\Models\Permission;
use Illuminate\Http\Request;
use Storage;

class AlbumController extends Controller
{
    private $searchFields = ['name'];

    public function __construct()
    {
        Permission::module_init($this, 'banner');
    }

    public function index()
    {
        $animations = Option::where('type', 'animation')->get();

        $listing = new ListingHelper('desc',10,'updated_at');

        $albums = $listing->simple_search(Album::class, $this->searchFields);

        // Simple search init data
        $filter = $listing->get_filter($this->searchFields);

        $searchType = 'simple_search';

//        $orderBys = ['name', 'updated_at'];
//        $orderDefault = 'updated_at';
//
//        $perPage = request('perPage') && is_numeric(request('perPage')) ? request('perPage') : 10;
//        $perPage = strtolower(request('perPage')) == "all" ? 9999999 : $perPage;
//
//        $orderBy = request('orderBy') && in_array(request('orderBy'), $orderBys) ? request('orderBy') : $orderDefault;
//        $sortBy = request('sortBy') ?? 'DESC';
//        $sortBy = $sortBy == 'ASC' ? 'ASC' : 'DESC';
//        $search = request('search') ?? '';
//        $showDeleted = (request('showDeleted') && request('showDeleted') == 'on') ? 'on' : '';
//        $filter = [
//            'perPage' => $perPage,
//            'orderBy' => $orderBy,
//            'sortBy' => $sortBy,
//            'showDeleted' => $showDeleted,
//            'search' => $search
//        ];
//
//        if ($showDeleted == 'on') {
//            $albums = Album::withTrashed()->where('id', '!=', 1)->where('name', 'like', '%'.$search.'%')->orderBy($orderBy, $sortBy)->paginate($perPage);
//        } else {
//            $albums = Album::where('id', '!=', 1)->where('name', 'like', '%'.$search.'%')->orderBy($orderBy, $sortBy)->paginate($perPage);
//
//        }
//
//        if ($perPage == 9999999) {
//            $perPage = 'All';
//        }

        return view('admin.banners.index', compact('albums', 'animations', 'filter', 'searchType'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $this->delete_temporary_banner_folder();

        $animations = Option::where('type', 'animation')->get();

        return view('admin.banners.create', compact('animations'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (Album::has_invalid_data() || Banner::has_invalid_data()) {
            $errors = Album::get_error_messages()
                ->merge(Banner::get_error_messages());

            return back()->withErrors($errors)->withInput();
        }

        $requestData = request()->all();

        $requestData['user_id'] = auth()->id();

        $album = Album::create($requestData);

        $banners = $this->set_order(request('banners'));

        $banners = $this->move_banner_to_official_folder($banners);

        $this->delete_temporary_banner_folder();

        $album->addBanners($banners);

        return redirect()->route('albums.index')->with('success', __('standard.banner.create_success'));
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Album  $album
     * @return \Illuminate\Http\Response
     */
    public function show(Album $album)
    {
        abort(404);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\Album  $album
     * @return \Illuminate\Http\Response
     */
    public function edit(Album $album)
    {
        $this->delete_temporary_banner_folder();

        $animations = Option::where('type', 'animation')->get();

        if ($album->type == 'main_banner') {
            return view('admin.banners.home', compact('album', 'animations'));
        }

        return view('admin.banners.edit', compact('album', 'animations'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Album  $album
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Album $album)
    {
    
        if (Album::has_invalid_data() || Banner::has_invalid_data()) {
            $errors = Album::get_error_messages()
                ->merge(Banner::get_error_messages());

            return back()->withErrors($errors)->withInput();
        }

        $banners = $this->set_order(request('banners'));

        $updateData = request()->all();
        $updateData['banner_type'] = $request->has('banner_type') ? 'video' : 'image';

        $newBanners = $this->get_new_banners($banners);
        $removeBanners = [];

        if ($album->banner_type != $updateData['banner_type'] || ($updateData['banner_type'] == 'video' && count($newBanners))) {
            if ($album->banners()->count()) {
                $removeBanners = $album->banners()->pluck('id')->toArray();
            }
        } else {
            $removeBanners = request('remove_banners');
        }

        $album->update($updateData);

        $this->update_banners($this->get_album_banners($banners));

        $this->remove_banners_from_album($removeBanners);

        $newBanners = $this->move_banner_to_official_folder($newBanners);

        $album->addBanners($newBanners);

        return redirect()->route('albums.index')->with('success', __('standard.banner.update_success'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param \App\Album $album
     * @return \Illuminate\Http\Response
     * @throws \Exception
     */
    public function destroy(Album $album)
    {
        $album->update(['user_id' => auth()->id()]);
        if ($album->delete()) {
            return back()->with('success', __('standard.banner.delete_success'));
        } else {
            return back()->with('error', __('standard.banner.delete_failed'));
        }
    }

    public function destroy_many()
    {
        $albumIds = explode(',', request('ids'));
        if (sizeof($albumIds) > 0 ) {
            $delete = app(AuditTrail::class)->deleteWhere(Album::whereIn('id', $albumIds));
            if ($delete) {
                return back()->with('success', __('standard.banner.delete_success'));
            }
        }

        return back()->with('error', 'Failed to delete an album.');

//        $albumIds = explode(',', request('ids'));
//        if (sizeof($albumIds) > 0 ) {
//            $deleteAlbumIds = [];
//            $linkedAlbumNames = '';
//            foreach($albumIds as $id) {
//                $album = Album::find($id);
//
//                if ($album) {
//                    if ($album->pages->count() > 0) {
//                        $errorMessage = 'Album '.$album->name.' is linked to page/s.';
//                        $linkedAlbumNames .= $errorMessage;
//                    } else {
//                        array_push($deleteAlbumIds, $album->id);
//                    }
//                }
//
//            }
//            $delete = Album::whereIn('id', $deleteAlbumIds)->delete();
//
//            if ($delete) {
//                if ($linkedAlbumNames == '') {
//                    return back()->with('success', 'Album deleted successfully!');
//                } else {
//                    return back()->with('success', 'Album deleted successfully!')
//                        ->with('error', $linkedAlbumNames);
//                }
//            }
//        }
    }

    public function restore($album)
    {
        Album::withTrashed()->findOrFail($album)->restore();

        return back()->with('success', __('standard.banner.restore_success'));
    }

    public function get_album_details(Album $album) {

        $banner_paths = $album->banners->map(function ($item, $key) {
            return $item->image_path;
        })->toArray();

        $returnData = [
            'banner_paths' => $banner_paths,
            'transition_in' => $album->animationIn->value,
            'transition_out' => $album->animationOut->value,
            'transition' => $album->transition,
            'effect' => $album->effect
        ];

        return response()->json($returnData);
    }

    public function quick_update(Request $request, Album $album)
    {
        if (Album::has_invalid_quick_edit_data()) {
            return back()->withErrors(Album::get_quick_edit_error_messages())->withInput();
        }

        $album->update(request()->all());

        if($album){
            return redirect()->route('albums.index')->with('success', __('standard.banner.update_success'));
        }

        return redirect()->route('albums.index');
    }

    public function upload(Request $request)
    {
        if ($request->hasFile('banner')) {

            $newFile = $this->upload_file_to_temporary_storage($request->file('banner'));

            return response()->json([
                'status' => 'success',
                'image_url' => $newFile['url'],
                'image_name' => $newFile['name'],
                'image_path' => $newFile['path'],
            ]);
        }

        return response()->json([
            'status' => 'failed',
            'image_url' => '',
            'image_name' => ''
        ]);
    }

    public function make_unique_file_name($folder, $fileName)
    {
        $fileNames = explode(".", $fileName);
        $count = 2;
        $newFilename = $fileNames[0].' ('.$count.').'.$fileNames[1];
        while(Storage::disk('public')->exists($folder.'/'.$newFilename)) {
            $count += 1;
            $newFilename = $fileNames[0].' ('.$count.').'.$fileNames[1];
        }

        return $newFilename;
    }

    public function upload_file_to_temporary_storage($file)
    {
        $temporaryFolder = 'temporary_banners'.auth()->id();
        $fileName = $file->getClientOriginalName();
        if (Storage::disk('public')->exists($temporaryFolder.'/'.$fileName)) {
            $fileName = $this->make_unique_file_name($temporaryFolder, $fileName);
        }

        $path = Storage::disk('public')->putFileAs($temporaryFolder, $file, $fileName);
        $url = Storage::disk('public')->url($path);

        return [
            'path' => $temporaryFolder.'/'.$fileName,
            'name' => $fileName,
            'url' => $url
        ];
    }


    public function get_album_banners($banners)
    {
        return array_filter($banners, function ($banner) {
            return isset($banner['id']);
        });
    }

    public function get_new_banners($banners)
    {
        return array_filter($banners, function ($banner) {
            return !isset($banner['id']);
        });
    }

    public function update_banners($banners)
    {
        foreach ($banners as $banner) {
            if ($banner) {
                Banner::find($banner['id'])->update($banner);
            }
        }
    }

    public function remove_banners_from_album($banners)
    {
        Banner::find($banners ?? [])->each(function ($banner, $key) {
            $imagePath = $this->get_banner_path_in_storage($banner->image_path);
            Storage::disk('public')->delete($imagePath);
            $banner->update(['user_id' => auth()->id()]);
            $banner->delete();

        });
    }

    public function set_order($banners = [])
    {
        $banners = $banners ?? [];

        $count = 1;
        foreach($banners as $key => $banner) {
            $banners[$key]['order'] = $count;
            $count += 1;
        }

        return $banners;
    }

    public function move_banner_to_official_folder($banners)
    {
        foreach ($banners as $key => $banner) {
            $temporaryPath = $this->get_banner_path_in_storage($banners[$key]['image_path']);
            $fileName = $this->get_banner_file_name($banners[$key]['image_path']);
            $bannerFolder = '';

            $banners[$key]['image_path'] = $this->move_to_banners_folder($temporaryPath, $bannerFolder.$fileName);
        }

        return $banners;
    }

    public function move_to_banners_folder($temporaryPath, $fileName)
    {
        $folder = 'banners/';
        if (Storage::disk('public')->exists($folder.$fileName)) {
            $fileName = $this->make_unique_file_name($folder, $fileName);
        }

        $newPath = $folder.$fileName;
        Storage::disk('public')->move($temporaryPath, $newPath);
        return Storage::disk('public')->url($newPath);
    }

    public function get_banner_path_in_storage($path)
    {
        $paths = explode('storage/', $path);

        if (count($paths) == 1) {
            return '';
        }

        return explode('storage/', $path)[1];
    }

    public function get_banner_file_name($path)
    {
        $temporaryFolder = 'temporary_banners'.auth()->id();
        return explode($temporaryFolder, $path)[1];
    }

    public function delete_temporary_banner_folder()
    {
        $temporaryFolder = 'temporary_banners'.auth()->id();
        $files = Storage::disk('public')->allFiles($temporaryFolder);
        $directories = Storage::disk('public')->allDirectories($temporaryFolder);
        Storage::disk('public')->delete($files);
        Storage::disk('public')->delete($directories);
//        Storage::disk('public')->deleteDirectory($temporaryFolder);
    }
}
