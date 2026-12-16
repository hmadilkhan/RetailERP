<?php

namespace App\Http\Controllers;

use App\inventory;
use App\Vendor;
use App\purchase;
use App\stock;
use App\posProducts;
use App\AddonCategory;
use App\Tag;
use App\Attribute;
use App\Addon;
use App\Brand;
use App\InventoryAddon;
use App\InventoryDealGeneral;
use App\InventoryDealDetail;
use App\InventoryVariation;
use App\InventoryVariationProduct;
use App\Models\InventoryType;
use App\Models\QuickBookSetting;
use App\WebsiteDetail;
use App\WebsiteProduct;
use Illuminate\Support\Facades\Session;
use Illuminate\Http\Request;
use App\Services\Inventory\BranchAvailabilityService;
use App\Services\Inventory\StockOpeningService;
use App\Services\Inventory\WebsiteVisibilityService;
use App\Services\Inventory\WebsiteStockService;
use App\Services\Website\ProductScheduleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Config;
use App\Traits\MediaTrait;
use Illuminate\Support\Str;
// use Illuminate\Support\Facades\Image;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
// use CloudinaryLabs\CloudinaryLaravel\Facades\Cloudinary;
use Exception;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;
// use Spatie\LaravelImageOptimizer\Facades\ImageOptimizer;
// use Spatie\ImageOptimizer\OptimizerChainFactory;
// use Spatie\ImageOptimizer\Optimizers\Jpegoptim;
// use Spatie\ImageOptimizer\Optimizer\PngOptimizer;


class InventoryController extends Controller
{
    use MediaTrait;

    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request, inventory $inventory, Brand $brand)
    {
        // return  InventoryDepartment::whereIn("department_id",ModelsInventory::whereIn("id",WebsiteProduct::where("website_id",41)->pluck("inventory_id"))->pluck("department_id"))->where('status',1)->select("code","department_id","department_name","website_department_name","slug","image","banner")->orderBy('priority','desc')->get();
        $department    = $inventory->department();
        $subdepartment = ''; //$inventory->subDepartment();
        $uom        = $inventory->uom();
        $branch     = $inventory->branch();
        // $inventory = ''; //$inventory->getData();
        $vendors    = DB::table("vendors")->where("status_id", 1)->where("user_id", session("company_id"))->get();
        $references = DB::select("SELECT * FROM `inventory_reference` where product_id IN (Select id from inventory_general where company_id = ?) and refrerence != '' GROUP by refrerence", [session('company_id')]);

        $websites   = DB::table("website_details")->where("company_id", session("company_id"))->where("status", 1)->get();
        // $websiteProducts = WebsiteProduct::with('websiteDetails')
        //                                  ->whereIn('website_id',WebsiteDetail::where("company_id", session("company_id"))
        //                                                               ->where("status", 1)->pluck('id')
        //                                           )
        //                                  ->select('id','website_id','inventory_id')
        //                                  ->where('status',1)
        //                                  ->get();
        $brandList  = $brand->getBrand();
        $tagsList   = Tag::getTags();

        //if(session("company_id") == 7 or session("company_id") ==  102 && Auth::user()->username != 'demoadmin'){ //or session("company_id") ==  102 session("company_id") == 7 or
        // if (in_array(session("company_id"), [7, 102]) && !in_array(Auth::user()->username, ['demoadmin'])) {
        $inventories = $inventory->getInventoryForPagewiseByFilters(
            $request->input('code', ''),
            $request->input('name', ''),
            $request->input('dept', ''),
            $request->input('sdept', ''),
            $request->input('rp', ''),
            $request->input('ref', ''),
            $request->boolean('inactive') ? 2 : 1,
            $request->boolean('nonstock') ? 1 : 0,
            $request->input('ba_branch')
        )->appends($request->query());

        // Branch Availability (Admin / Sub-Admin): bulk button, badge, filter
        $baBranches = [];
        $baCounts = [];
        if (in_array((int) session('roleId'), [2, 17], true) && BranchAvailabilityService::ready()) {
            $baService = app(BranchAvailabilityService::class);
            $baBranches = $baService->branches((int) session('company_id'));
            if (count($baBranches) > 1) {
                $baCounts = $baService->disabledCounts((int) session('company_id'), collect($inventories->items())->pluck('id')->all());
            } else {
                $baBranches = [];
            }
        }
        // Website timing badge
        $wtSummaries = app(ProductScheduleService::class)->summaries(collect($inventories->items())->pluck('id')->map(fn ($id) => (int) $id)->all());
        $wtReady = ProductScheduleService::ready();
        $wsReady = WebsiteStockService::ready();
        $wsOut = array_flip(app(WebsiteStockService::class)->outOfStockIds(collect($inventories->items())->pluck('id')->all()));

        // Stock Opening (list se) — sirf "Stock Opening" page ki ijazat wale role
        $stockOpening = app(StockOpeningService::class);
        $soAllowed = $stockOpening->allowed();
        $soBranches = $soAllowed ? $stockOpening->branches() : [];

        // if(Auth::user()->username == 'demoadmin'){
        //    return $inventories;
        // }
        $inventory = '';
        // if (in_array(Auth::user()->username, ['fn1009'])) {
        //     return view('Inventory.inventory', compact('inventory', 'inventories', 'department', 'subdepartment', 'uom', 'branch', 'vendors', 'references', 'websites', 'tagsList', 'brandList'));
        // } else {
            return view('v2.inventory.list', compact('inventory', 'inventories', 'department', 'subdepartment', 'uom', 'branch', 'vendors', 'references', 'websites', 'tagsList', 'brandList', 'baBranches', 'baCounts', 'wtSummaries', 'wtReady', 'wsReady', 'wsOut', 'soAllowed', 'soBranches'));
        // }
        // } else {
        //     $inventory = '';
        //     return view('Inventory.lists', compact('inventory', 'department', 'subdepartment', 'uom', 'branch', 'vendors', 'references', 'websites', 'tagsList', 'brandList'));
        // }
    }

    public function getInventory(inventory $inventory)
    {
        $inventory = $inventory->getData();
        return $inventory;
    }

    function fetchData(Request $request, inventory $inventory)
    {
        if ($request->ajax()) {
            $inventories = $inventory->getInventoryForPagewiseByFilters($request->code, $request->name, $request->dept, $request->sdept, $request->rp, $request->ref, $request->status, $request->nonstock);
            return view('Inventory.inventory_table', compact('inventories'))->render();
        }
    }


    public function getDeparmtent_wise_Inventory(Request $request)
    {
        return DB::table('inventory_general')->where('sub_department_id', $request->id)->get();
    }

    public function getInactiveInventory(inventory $inventory)
    {
        $inventory = $inventory->getInactiveData();
        return $inventory;
    }

    public function getNonStockInventory(Request $request, inventory $inventory)
    {
        $inventory = $inventory->getNonStockInventory($request->code, $request->name, $request->dept, $request->sdept, $request->rp, $request->ref);
        return $inventory;
    }

    public function getInventoryByName(Request $request, inventory $inventory)
    {
        $inventory = $inventory->getDataByName($request->code, $request->name, $request->dept, $request->sdept, $request->rp, $request->ref);
        return $inventory;
    }

    public function getInactiveInventoryBySearch(Request $request, inventory $inventory)
    {
        $inventory = $inventory->getInactiveInventoryBySearch($request->code, $request->name, $request->dept, $request->sdept, $request->ref);
        return $inventory;
    }

    public function autoGenerateCode(Request $request, inventory $inventory)
    {
        $code = "";
        if ($request->departmentId != "" && $request->subdepartmentId != "") {
            $result = $inventory->getDepartAndSubDepart($request->departmentId, $request->subdepartmentId);
            if (!empty($result) && $result[0]->deptcode != "") {
                $code = $result[0]->deptcode . "-" . $result[0]->sdeptcode . "-" . rand(1000, 9999);
            } else {
                $code = substr($result[0]->department_name, 0, 1) . substr($result[0]->sub_depart_name, 0, 1) . "-" . rand(1000, 9999);
            }
            return response()->json(["status" => 200, "code" => $code, "result" => $result]);
        } else {
            return response()->json(["status" => 500, "code" => ""]);
        }
    }

    public function getWebsiteType(Request $request){
        $result = DB::table('website_details')->where('company_id',session('company_id'))->where('id',$request->code)->where('status',1)->first();

         if($result != null){
            $result = $result->type;
         }
      return response()->json($result,200);
    }

    public function insert(Request $request, inventory $inventory, purchase $purchase, stock $stock)
    {
        //$websiteMode = 1; // website mode "retail" and "restaurent" use of purpose image size
//regex:/^[a-zA-Z0-9\s]+$/ old regex

// /^[a-zA-Z0-9\s\x{0600}-\x{06FF}\x{0750}-\x{077F}\-\(\)\.\+\/]+$/u (01/01/2025)
        $rules = [
            'code'          => 'required',
            'name'          => 'required|regex:/^[a-zA-Z0-9\s\x{0600}-\x{06FF}\x{0750}-\x{077F}\-\(\)\.]+$/u',
            'reminder'      => 'required',
            'uom'           => 'required',
            'cuom'          => 'required',
            'depart'        => 'required',
            'subDepart'     => 'required',
            'rp'            => 'required|numeric|min:0',
            'ap'            => 'required|numeric|min:0',
            'cost_price'    => 'nullable|numeric|min:0',
            'taxrate'       => 'nullable|numeric|min:0',
            'taxamount'     => 'nullable|numeric|min:0',
            'wp'            => 'nullable|numeric|min:0',
            'dp'            => 'nullable|numeric|min:0',
            'op'            => 'nullable|numeric|min:0',
            'weight'        => 'nullable|numeric|min:0',
            'priority'      => 'nullable|integer',
            'product_mode'  => 'required',
            // 'image'         => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,tiff|min:10|max:100',
            'image'       => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120',

        ];

        if(isset($request->chkactive)) {
            $rules['poscode'] = 'required';
            $rules['posname'] = 'required';
            $rules['posuom'] = 'required';
            $rules['posprice'] = 'required|numeric|min:0';
        }

        if(isset($request->chkstock)) {
            $rules['stock_cost'] = 'required|numeric|min:0';
            $rules['stock_qty'] = 'required|numeric|min:0';
        }

        if(isset($request->showProductWebsite) && !empty($request->website) && $request->op == 0) {
            $rules['op'] = 'required';
        }

        $this->validate($request, $rules);

        if ($packError = $this->packUomError($request)) {
            return back()->withErrors(['pack_qty' => $packError])->withInput();
        }

        // if (!empty($request->website)) {
        //     $result =  WebsiteDetail::where('company_id', session('company_id'))->where('id', $request->website)->first();
        //     if (isset($result->type) && $result->type == 'restaurant') {
        //         $websiteMode = 0;
        //     }
        // }
        $check = QuickBookSetting::where('company_id', session('company_id'))->count();
        $imageName = NULL;
        $imageData = NULL;
        if (!empty($request->file('image'))) {
            $image = $request->file('image');

            // if (!in_array(session('company_id'), [95, 102, 104]) && !in_array(Auth::user()->username,['demoadmin','fnkhan'])) {

            $request->validate([
                'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            ]);
            // }

            // $imageName = time() . '-' . pathinfo($image->getClientOriginalName(), PATHINFO_FILENAME);

            // if (in_array(session('company_id'), [95, 102, 104]) || in_array(Auth::user()->username,['demoadmin','fnkhan'])) { //cloudinary image save fro kashee
            //     $transformationArray = [];

            //     if (!isset($request->actual_image_size)) {
            //         $transformationArray['width']  = 400;
            //         $transformationArray['height'] = 400;
            //         $transformationArray['crop']   = 'scale';
            //     }
            //     $transformationArray['quality']  = 'auto';
            //     $transformationArray['fetch']    = 'auto';

            //     $company_name = DB::table('company')->where('company_id', session('company_id'))->first();

            //     $folder = strtolower(str_replace(' ','',$company_name->name));

            //     $imageData = Cloudinary::upload($image->getRealPath(), [
            //                             'public_id'      => strtolower($imageName),
            //                             'folder'         => $folder,
            //                             'transformation' => $transformationArray
            //                         ])->getSecurePath();
            // } else {
            $transFormation = [];
            if (!isset($request->actual_image_size)) {
                $transFormation['width']  = 400;
                $transFormation['height'] = 400;
            }
            $returnImageValue = $this->uploads($request->file('image'), "images/products/", "", $transFormation);
            $imageName = $returnImageValue['fileName'];

            // }
        }

        $fields = [
            'company_id'          => session('company_id'),
            'department_id'       => $request->depart,
            'sub_department_id'   => $request->subDepart,
            'uom_id'              => $request->uom,
            'cuom'                => $request->cuom,
            'cuom2'               => $request->filled('cuom2') ? $request->cuom2 : null,
            'weight_qty2'         => $request->filled('weight2') ? $request->weight2 : null,
            'pack_uom'            => $request->filled('pack_uom') ? $request->pack_uom : null,
            'pack_qty'            => $request->filled('pack_qty') ? $request->pack_qty : null,
            'product_mode'        => $request->product_mode,
            'priority'            => $request->priority,
            'item_code'           => $request->code,
            'product_name'        => $request->name,
            'product_description' => $request->description,
            'inventory_type_id'   => $request->filled('inventory_type') ? $request->inventory_type : 1,
            'image'               => $imageName,
            'url'                 => $imageData,
            'status'              => 1,
            'created_at'          => date('Y-m-d H:s:i'),
            'updated_at'          => date('Y-m-d H:s:i'),
            'weight_qty'          => $request->weight,
            'slug'                => strtolower(str_replace(' ', '-', $request->name)) . "-" . strtolower(Str::random(4)),
            'is_deal'             => (isset($request->is_deal) ? 1 : 0),
            'short_description'   => htmlentities($request->input('sdescription')),
            'details'             => htmlentities($request->details),
            'brand_id'            => $request->brand,
            'actual_image_size'   => isset($request->actual_image_size) ? 1 : 0,
            'meta_title'          => $request->meta_title,
            'meta_description'    => $request->meta_description,
            'product_description_resturant_website'  => $request->product_description_resturant_website,
            'pct_code'  => $request->pctcode,
            'needs_qb_insert'  => (($check > 0) ? 1 : 0) ,
        ];
        $productid = $inventory->insert($fields);
        $result = $inventory->ReminderInsert($productid, $request->reminder);

        //Inventory Images Here
        // if (!empty($request->image)) {
        //     foreach ($data  as $value) {
        //         DB::table("inventory_images")->insert([
        //             "item_id" => $productid,
        //             "image" => $value
        //         ]);
        //     }
        // }


        //Inventory References Here
        $ref = explode(",", $request->reference);
        foreach ($ref as $value) {
            DB::table("inventory_reference")->insert([
                "product_id" => $productid,
                "refrerence" => $value
            ]);
        }

        //inventory price insert here
        $items = [
            'cost_price'      => $request->input('cost_price') ?? 0,
            'actual_price'    => $request->ap,
            'tax_rate'        => $request->input('taxrate') ?? 0,
            'tax_amount'      => $request->input('taxamount') ?? 0,
            'retail_price'    => $request->rp,
            'wholesale_price' => $request->input('wp') ?? 0,
            'online_price'    => $request->input('op') ?? 0,
            'discount_price'  => $request->input('dp') ?? 0,
            'product_id'      => $productid,
            'status_id'       => 1,
        ];
        $price = $inventory->insertgeneral('inventory_price', $items);

        //check product mode agar 3 hoga to POS product k table m insert krwana ha warna nahi
        if ($request->product_mode == 3) {
            if ($request->chkactive == "on") {
                //pos product m insert krwana ha
                $items = [
                    'item_code' => $request->poscode,
                    'item_name' => $request->posname,
                    'uom' => $request->posuom,
                    'product_id' => $productid,
                    'branch_id' => session("branch"),
                    'image' => $imageName,
                    'quantity' => 1,
                    'status_id' => 1,
                ];
                $itemid = $inventory->insertgeneral('pos_products_gen_details', $items);

                //pos price m insert
                $items = [
                    'retail_price' => $request->posprice,
                    'wholesale_price' => 0,
                    'online_price' => 0,
                    'discount_price' => 0,
                    'pos_item_id' => $itemid,
                    'status_id' => 1,
                    'date' => date('Y-m-d'),
                ];
                $price = $inventory->insertgeneral('pos_product_price', $items);
            }
        }

        //Stock Opening Code Here
        if ($request->chkstock == "on") {
            $grn = $purchase->getGrn();
            $grn = $grn + 1;
            $gen = [
                'GRN' => "GRN-" . $grn,
                'user_id' => session('userid'),
                'created_at' => date('Y-m-d H:s:i'),
                'updated_at' => date('Y-m-d H:s:i'),
            ];
            $gen_res = $purchase->receiving_general($gen);

            $fields = [
                'GRN' => $gen_res,
                'item_id' => $productid,
                'qty_rec' => $request->stock_qty,
            ];

            $items = [
                'grn_id' => $gen_res,
                'product_id' => $productid,
                'uom' => $request->uom,
                'cost_price' => $request->stock_cost,
                'retail_price' => 0,
                'wholesale_price' => 0,
                'discount_price' => 0,
                'qty' => $request->stock_qty,
                'balance' => $request->stock_qty,
                'status_id' => 1,
                'branch_id' =>  session("branch"),
            ];

            $stock_id = DB::table('purchase_rec_stock_opening')->insertGetId($fields);
            $lastStock = $stock->getLastStock($productid);
            $stk = empty($lastStock) ? 0 : $lastStock[0]->stock;
            $stk = $stk + $request->stock_qty;

            $report = [
                'date' => date('Y-m-d H:s:i'),
                'product_id' => $productid,
                'foreign_id' => $stock_id,
                'branch_id' =>  session("branch"),
                'qty' => $request->stock_qty,
                'stock' => $request->stock_qty,
                'cost' => $request->stock_cost,
                'retail' => $request->rp,
                'narration' => 'Stock Opening',
            ];

            $stock_report = $stock->stock_report($report);

            DB::table('inventory_stock')->insert($items);
        }

        $terminals = DB::table("terminal_details")->where("branch_id", session("branch"))->where("status_id", 1)->get();
        foreach ($terminals as $value) {
            $items = [
                "branchId" => session("branch"),
                "terminalId" => $value->terminal_id,
                "productId" => $productid,
                "status" => 1,
                "date" => date("Y-m-d"),
                "time" => date("H:i:s"),
            ];
            DB::table("inventory_download_status")->insert($items);
        }

        $this->saveBranchAvailability($request, (int) $productid);
        if (!empty($request->chkstock)) {
            app(BranchAvailabilityService::class)->warnIfDisabled((int) session('branch'), [(int) $productid]); // BA.6
        }

        if (!empty($request->vendor)) {
            foreach ($request->vendor as $singleVendor) {
                DB::table('vendor_product')->insert([
                    "vendor_id" => $singleVendor,
                    "product_id" => $productid,
                    "status" => 1,
                ]);
            }
        }

        if (!empty($request->website) && isset($request->showProductWebsite)) {
            // foreach ($request->website as $website) {
            WebsiteProduct::create([
                "website_id"    => $request->website,
                "inventory_id"  => $productid,
            ]);
            // }
        }

        if (!empty($request->tags)) {
            foreach ($request->tags as $val) {
                DB::table('inventory_tags')->insert([
                    "inventory_id" => $productid,
                    "tag_id"     => $val,
                    'created_at'   => date("Y-m-d H:i:s")
                ]);
            }
        }

        //Product Gallery
        if (!empty($request->file('prodgallery'))) {
            $count = 1;
            foreach ($request->file('prodgallery') as $val) {
                $prodGallery = $val;
                $imageName   = null;
                // $response    = Image::make($image)
                //     ->save(public_path('storage/images/products/' . $imageName));

                // if (in_array(session('company_id'), [95, 102, 104]) || in_array(Auth::user()->username,['demoadmin','fnkhan'])) { //cloudinary image save fro kashee
                //     $transformationArray = [];
                //     $transformationArray['quality']  = 'auto';
                //     $transformationArray['fetch']    = 'auto';

                //     $company_name = DB::table('company')->where('company_id', session('company_id'))->first();

                //     $folder = strtolower(str_replace(' ','',$company_name->name));

                //     $imageName   = $productid.time().'-'.$count;

                //     $imageData = Cloudinary::upload($prodGallery->getRealPath(), [
                //                             'public_id'      => strtolower($imageName),
                //                             'folder'         => $folder,
                //                             'transformation' => $transformationArray
                //                         ])->getSecurePath();

                // }else{
                $path = '/images/products/';
                $returnImageValue = $this->uploads($prodGallery, $path);
                $imageName = $returnImageValue['fileName'];
                // }

                if ($imageName != null) {
                    DB::table('inventory_images')->insert([
                        "item_id" => $productid,
                        "image"   => $imageName,
                    ]);

                    $count++;
                }
            }
        }

        //Product video
        if (!empty($request->file('prodvideo'))) {
            $prodVideo     = $request->file('prodvideo');
            $path          = '/video/products/';
            $prodVideoName = $this->uploads($request->file('prodvideo'), $path);

            if (isset($prodVideoName['filename'])) {

                DB::table('inventory_video')->insert([
                    "inventory_id" => $productid,
                    "file"         => $prodVideoName['filename'],
                    'created_at'   => date("Y-m-d H:i:s")
                ]);
            }
        }

        $this->sendPushNotification($request->code, $request->name, "store");
        return  redirect()->back();
    }

    public function autoGenerateCode_duplicateProduct($departmentId,$subDepartmentId,inventory $inventory)
    {
        if ($departmentId != "" && $subDepartmentId != "") {
            $result = $inventory->getDepartAndSubDepart($departmentId, $subDepartmentId);
            if ($result != null) {
                // return substr($result[0]->department_name, 0, 1) . substr($result[0]->sub_depart_name, 0, 1) . "-" . rand(1000, 9999);

                $isUnique = false;
                while (!$isUnique) {
                    // Generate the ID
                    $generatedId = substr($result[0]->department_name, 0, 1) . substr($result[0]->sub_depart_name, 0, 1) . "-" . rand(1000, 9999);

                    // Check if the ID already exists in the inventory database
                    if ($inventory->itemCode_checkExists($generatedId)) {
                        // If ID exists, generate a new one
                        continue;
                    } else {
                        // If ID doesn't exist, it's unique, so break the loop
                        $isUnique = true;
                    }
                }

                // Return the unique generated ID
                return $generatedId;
            }
            return null;
        }
        return null;
    }

    public function duplicateProductToGeneralInventory(Request $request, inventory $inventory){
    try {
        // Validate the product ID
        if (empty($request->productId)) {
            return response()->json("Invalid product", 500);
        }

        $inventoryId = $request->productId;
        $productName = $request->productName;

        // Fetch the existing inventory record
        $inventory_record = DB::table('inventory_general')
            ->where('id', $inventoryId)
            ->where('company_id', session('company_id'))
            ->first();

        if ($inventory_record == null) {
            return response()->json("This " . $productName . " product not found", 500);
        }

        DB::beginTransaction();

        // Initialize image name
        $imageName = NULL;

        // Handle image cloning with a new unique name
        if ($inventory_record->image != null ) {
            $originalImageName = $inventory_record->image;
           if(Storage::disk('public')->exists('images/products/' . $originalImageName)){
            // Generate a new image name by appending a random string or timestamp
            $imageName = pathinfo($originalImageName, PATHINFO_FILENAME) . '-' . time() . '.' . pathinfo($originalImageName, PATHINFO_EXTENSION);
            // Copy the image to the new name
            Storage::disk('public')->copy('images/products/' . $originalImageName, 'images/products/' . $imageName);
          }
        }

        // Generate item code
        $item_code = $this->autoGenerateCode_duplicateProduct($inventory_record->department_id, $inventory_record->sub_department_id,$inventory);

        // Prepare product fields for insertion
        $fields = [
            'company_id'          => session('company_id'),
            'department_id'       => $inventory_record->department_id,
            'sub_department_id'   => $inventory_record->sub_department_id,
            'uom_id'              => $inventory_record->uom_id,
            'cuom'                => $inventory_record->cuom,
            'cuom2'               => $inventory_record->cuom2 ?? null,
            'weight_qty2'         => $inventory_record->weight_qty2 ?? null,
            'pack_uom'            => $inventory_record->pack_uom ?? null,
            'pack_qty'            => $inventory_record->pack_qty ?? null,
            'product_mode'        => $inventory_record->product_mode,
            'priority'            => $inventory_record->priority,
            'item_code'           => $item_code,
            'product_name'        => $inventory_record->product_name,
            'product_description' => $inventory_record->product_description,
            'image'               => $imageName,
            'status'              => 1,
            'created_at'          => now(),
            'updated_at'          => now(),
            'weight_qty'          => $inventory_record->weight_qty,
            'slug'                => strtolower(str_replace(' ', '-', $inventory_record->product_name)) . "-" . strtolower(Str::random(4)),
            'is_deal'             => $inventory_record->is_deal,
            'short_description'   => $inventory_record->short_description,
            'details'             => $inventory_record->details,
            'brand_id'            => $inventory_record->brand_id,
            'actual_image_size'   => $inventory_record->actual_image_size,
        ];

        // Insert the new product and get the product ID
        $productid = $inventory->insert($fields);

        // Handle quantity reminder (if any)
        $check_QtyReminder = DB::table('inventory_qty_reminders')->where('inventory_id', $inventory_record->id)->first();
        if ($check_QtyReminder != null) {
            $result = $inventory->ReminderInsert($productid, $check_QtyReminder->reminder_qty);
        }

        // Clone inventory references
        $get_inventory_refrences = DB::table("inventory_reference")->where('product_id', $inventory_record->id)->get();
        if ($get_inventory_refrences != null) {
            foreach ($get_inventory_refrences as $value) {
                DB::table("inventory_reference")->insert([
                    "product_id" => $productid,
                    "refrerence" => $value->refrerence
                ]);
            }
        }

        // Clone inventory price details
        $inventory_price_record = DB::table('inventory_price')
            ->where('product_id', $inventory_record->id)
            ->where('status_id', 1)
            ->first();
        if ($inventory_price_record != null) {
            $items = [
                'cost_price'      => $inventory_price_record->cost_price,
                'actual_price'    => $inventory_price_record->actual_price,
                'tax_rate'        => $inventory_price_record->tax_rate,
                'tax_amount'      => $inventory_price_record->tax_amount,
                'retail_price'    => $inventory_price_record->retail_price,
                'wholesale_price' => $inventory_price_record->wholesale_price,
                'online_price'    => $inventory_price_record->online_price,
                'discount_price'  => $inventory_price_record->discount_price,
                'product_id'      => $productid,
                'status_id'       => 1,
            ];
            $price = $inventory->insertgeneral('inventory_price', $items);
        }

        // Clone terminal details
        $terminals = DB::table("terminal_details")
            ->where("branch_id", session("branch"))
            ->where("status_id", 1)
            ->get();

        foreach ($terminals as $value) {
            $items = [
                "branchId"   => session("branch"),
                "terminalId" => $value->terminal_id,
                "productId"  => $productid,
                "status"     => 1,
                "date"       => now()->toDateString(),
                "time"       => now()->toTimeString(),
            ];
            DB::table("inventory_download_status")->insert($items);
        }

        // Clone vendor product details
        $get_venderProduct = DB::table('vendor_product')
            ->where('product_id', $inventory_record->id)
            ->where('status', 1)
            ->get();

        if ($get_venderProduct != null) {
            foreach ($get_venderProduct as $singleVendor) {
                DB::table('vendor_product')->insert([
                    "vendor_id" => $singleVendor->vendor_id,
                    "product_id" => $productid,
                    "status" => 1,
                ]);
            }
        }

        // Clone product gallery with unique image names
        $get_productGallery = DB::table('inventory_images')
            ->where('item_id', $inventory_record->id)
            ->get();
        if ($get_productGallery != null) {
            $count = 1;
            foreach ($get_productGallery as $val) {
                $originalImageName = $val->image;
                // Generate a new image name by appending a random string or timestamp
                $imageName = pathinfo($originalImageName, PATHINFO_FILENAME) . '-' . time() . '.' . pathinfo($originalImageName, PATHINFO_EXTENSION);
                if(Storage::disk('public')->exists('images/products/'.$originalImageName)){
                    // Copy the image to the new name
                    Storage::disk('public')->copy('images/products/' . $originalImageName, 'images/products/' . $imageName);

                if ($imageName != null) {
                    DB::table('inventory_images')->insert([
                        "item_id" => $productid,
                        "image"   => $imageName,
                    ]);
                    $count++;
                }
            }
          }
        }

        // Clone product video
        $get_productVideo = DB::table('inventory_video')
                                ->where('inventory_id', $inventory_record->id)
                                ->first();

        if ($get_productVideo != null) {
            $originalVideoName = $get_productVideo->file;
            // Generate a new video name by appending a random string or timestamp
            $videoName = pathinfo($originalVideoName, PATHINFO_FILENAME) . '-' . time() . '.' . pathinfo($originalVideoName, PATHINFO_EXTENSION);
            if(Storage::disk('public')->exists('video/products/'.$originalVideoName)){
            // Copy the video to the new name
            Storage::disk('public')->copy('video/products/' . $originalVideoName, 'video/products/' . $videoName);


            // $prodVideo = Storage::disk('public')->get('/video/products/' . $get_productVideo->prodvideo);
            // $path = '/video/products/';
            // $prodVideoName = $this->uploads($prodVideo, $path);

            if ($videoName != null) {
                DB::table('inventory_video')->insert([
                    "inventory_id" => $productid,
                    "file"         => $videoName,
                    'created_at'   => now(),
                ]);
            }
          }
        }

        // Send push notification
        $this->sendPushNotification($item_code, $inventory_record->product_name, "store");

        // Commit the transaction
        DB::commit();

        return response()->json("Success!", 200);

    } catch (\Exception $e) {
        // Rollback transaction in case of error
        DB::rollBack();
        return response()->json(['error' => $e->getMessage()], 500);
    }
}


    public function getProduct_attribute(Request $request, Brand $brand)
    {
        $columnName = $request->control;

        if ($columnName == 'brand') {

            return $brand->getBrand();
        } elseif ($columnName == 'tag') {
           if(isset($request->product)){
            $productId = $request->product;
            return DB::table('tags as t')
                        ->leftJoin('inventory_tags as it', function ($join) use ($productId) {
                            $join->on('t.id', '=', 'it.tag_id')
                                ->where('it.inventory_id', '=', $productId)
                                ->where('it.status',1);
                        })
                        ->select('t.id', 't.name', 'it.inventory_id')
                        ->get();
            // return  DB::table('inventory_tags')
            //            ->leftJoin('tags','')
            //            ->where([
            //                 "inventory_id" => $request->product,
            //                 "status"       => 1
            //             ])->get();
           }
            return Tag::getTags();
        } else {
            return response()->json('Error invalid parameter values.', 500);
        }
    }

    public function insertProduct_attribute(Request $request)
    {

        $columnName = $request->control;

        if ($columnName == 'brand') {

            if (Brand::where('company_id', session('company_id'))->where('name', $request->value)->count() > 0) {
                return response()->json('This ' . $request->value . ' brand already exists.', 409);
            }

            return Brand::create(['name' => $request->value, 'slug' => preg_replace("/[\s_]/", "-", strtolower($request->value)), 'company_id' => session('company_id'), 'created_at' => date('Y-m-d H:i:s')]) ? response()->json('success', 200) : response()->json('Error record is not saved.', 500);
        } elseif ($columnName == 'tag') {

            if (Tag::where('company_id', session('company_id'))->where('status',1)->where('name', $request->value)->count() > 0) {
                return response()->json('This ' . $request->value . ' brand already exists.', 409);
            }

             $result = Tag::create([
                            'name' => $request->value,
                            'slug' => preg_replace("/[\s_]/", "-", strtolower($request->value)),
                            'company_id' => session('company_id'),
                            'created_at' => date('Y-m-d H:i:s')
                        ]);
            if($result && isset($request->products) && count($request->products) > 0){
                foreach ($request->products as $productid) {
                        $existsProduct =  DB::table('inventory_tags')->where('tag_id', $result->id)->where('inventory_id', $productid)->where('status', 1)->count();
                        if ($existsProduct == 0) {
                            DB::table('inventory_tags')->insert([
                                "inventory_id" => $productid,
                                "tag_id"       => $result->id,
                                'created_at'   => date("Y-m-d H:i:s")
                            ]);
                        }
                }
            }

            return ($result) ? response()->json('success', 200) : response()->json('Error record is not saved.', 500);
        } elseif ($columnName == 'attribute') {

            if (Attribute::where('company_id', session('company_id'))->where('name', $request->value)->count() > 0) {
                return response()->json('This ' . $request->value . ' brand already exists.', 409);
            }

            return Attribute::create(['name' => $request->value, 'company_id' => session('company_id'), 'created_at' => date('Y-m-d H:i:s')]) ? response()->json('success', 200) : response()->json('Error record is not saved.', 500);
        } else {
            return response()->json('Error invalid parameter values.', 500);
        }
    }

    public function updateProductTags(Request $request){
       try{
        if (!empty($request->tags)) {
            DB::table('inventory_tags')->where("inventory_id",$request->product)->update(['status'=>0]);
            foreach ($request->tags as $val) {
                DB::table('inventory_tags')->insert([
                    "inventory_id" => $request->product,
                    "tag_id"     => $val,
                    'created_at'   => date("Y-m-d H:i:s")
                ]);
            }
        }

        return response()->json('Success!',200);
     }catch(Exception $e){
        return response()->json($e->getMessage(),500);
     }
    }

    public function setProductAttribute_update(Request $request)
    {
        if (!empty($request->website)) {
            foreach ($request->inventid as $productid) {
                // 4 = linked, sirf website timing ke bahar chhupa — dobara link nahi (warna website pe do baar)
                $existsProduct =  WebsiteProduct::where('website_id', '=', $request->website)->where('inventory_id', '=', $productid)->whereIn('status', WebsiteVisibilityService::ACTIVE)->count();
                if ($existsProduct == 0) {

                    WebsiteProduct::create([
                        "website_id"   => $request->website,
                        "inventory_id" => $productid,
                        "status"       => 1
                    ]);

                    WebsiteProduct::where('website_id', '!=', $request->website)
                        ->where('inventory_id', $productid)
                        ->whereIn('status', WebsiteVisibilityService::ACTIVE)
                        ->update(['status' => 0, 'updated_at' => date("Y-m-d H:i:s")]);

                    // naya link = website pe dikhe; pehle ki chhupi link (koi bhi website) bekaar
                    WebsiteVisibilityService::clearHidden([$productid]);
                }
            }
            app(ProductScheduleService::class)->sync(array_map('intval', (array) $request->inventid)); // timing ke bahar → 4
            return response()->json('success', 200);
        } elseif (!empty($request->brand)) {
            foreach ($request->inventid as $productid) {
                DB::table('inventory_general')
                    ->where('id', $productid)
                    ->update([
                        "brand_id" => $request->brand,
                    ]);
            }
            return response()->json('success', 200);
        } elseif (!empty($request->tags)) {
            foreach ($request->inventid as $productid) {
                foreach ($request->tags as $val) {
                    $existsProduct =  DB::table('inventory_tags')->where('tag_id', $val)->where('inventory_id', $productid)->where('status', 1)->first();
                    if ($existsProduct == null) {
                        DB::table('inventory_tags')->insert([
                            "inventory_id" => $productid,
                            "tag_id"       => $val,
                            'created_at'   => date("Y-m-d H:i:s")
                        ]);
                    }
                }
            }
            return response()->json('success', 200);
        } else {
            return redirect()->route('invent-list');
        }
    }


    public function getInventoryDeals(Request $request)
    {

        return DB::table('inventory_deal_general')->whereIn(
            'inventory_deal_id',
            DB::table('inventory_general')
                ->where('company_id', session('company_id'))
                ->where('status', 1)
                ->pluck('id')
        )
            ->join('addon_categories', 'addon_categories.id', 'inventory_deal_general.group_id')
            ->where('inventory_deal_general.status', 1)
            ->select('inventory_deal_general.*', 'addon_categories.name', 'addon_categories.type as group_type')
            ->get();
    }

    public function getInventoryDeals_prodValues(Request $request)
    {
        return DB::table('inventory_deal_details')
            ->join('inventory_general', 'inventory_general.id', 'inventory_deal_details.product_id')
            ->join('inventory_department', 'inventory_department.department_id', 'inventory_general.department_id')
            ->join('inventory_sub_department', 'inventory_sub_department.sub_department_id', 'inventory_general.sub_department_id')
            ->where(['inventory_deal_details.inventory_general_id' => $request->id, 'inventory_deal_details.status' => 1])
            ->select('inventory_deal_details.*', 'inventory_department.department_name', 'inventory_sub_department.sub_depart_name')
            ->get();
        // $getRecord = DB::table('inventory_deal_details')->whereIn('inventory_general_id',DB::table('inventory_deal_general')
        //                                                                     		  ->where('inventory_deal_id',$request->prod_id)
        //                                                                     		  ->where('group_id',$request->group_id)
        //                                                                     		  ->pluck('id')
        //                                                     )
        //                                         ->join('addons','addons.id','inventory_deal_details.sub_group_id')
        //                                         ->join('inventory_general','inventory_general.id','addons.inventory_product_id')
        //                                         ->join('inventory_department','inventory_department.department_id','inventory_general.department_id')
        //                                         ->where('inventory_deal_details.status',1)
        //                                         ->select('inventory_deal_details.*','addons.inventory_product_id','addons.name','addons.quantity','inventory_department.department_name')
        //                                         ->get();
        //   return $getRecord;
        // $productId = [];

        // $departmentId = $getRecord[0]->department_id;

        // foreach($getRecord as $val){
        //     array_push($productId,$val->inventory_product_id);
        // }

        // return response()->json(['departmentId'=>$departmentId,'productId'=>$productId]);
    }

    public function storeDeal(Request $request)
    {
        try {
            $count = AddonCategory::whereIn("id", DB::table('inventory_deal_general')->where('inventory_deal_id', $request->inventory_id)->where('status', 1)->pluck('group_id'))->where("status", 1)->where("name", $request->group_name)->count();

            if ($count != 0) {
                return response()->json(["status" => 409, "contrl" => "group_name", "msg" => "This " . $request->group_name . " group name is already taken from product " . $request->inventory_name]);
            }

            // 			if($count == 0){
            $getAddonCategoryId = AddonCategory::create([
                "name"               => $request->group_name,
                "show_website_name"  => $request->group_name,
                "user_id"            => auth()->user()->id,
                "company_id"         => session("company_id"),
                "type"               => $request->group_type,
                "is_required"        => 1,
                "mode"                 => 'groups',
                "addon_limit"        => isset($request->selection_limited) ? $request->selection_limited : 0,
            ]);

            if ($getAddonCategoryId) {
                $getproducts = $request->products;
                foreach ($getproducts as $prod_val) {
                    $getInventoryName = DB::table('inventory_general')->where('id', $prod_val)->first();
                    Addon::create([
                        "inventory_product_id"   => $prod_val,
                        "name"                   => $getInventoryName->product_name,
                        "addon_category_id"      => $getAddonCategoryId->id,
                        "user_id"                => auth()->user()->id,
                    ]);
                }

                $getInventoryDealGeneral_ID = InventoryDealGeneral::create([
                    'inventory_deal_id' => $request->inventory_id,
                    'group_id'          => $getAddonCategoryId->id,
                    'status'            => 1,
                    'created_at'        => date("Y-m-d H:i:s"),
                    'updated_at'        => date("Y-m-d H:i:s"),
                ]);

                if ($getInventoryDealGeneral_ID) {
                    $getDealGroup_values = Addon::where('addon_category_id', $getAddonCategoryId->id)->get();
                    foreach ($getDealGroup_values  as $prod_val) {
                        InventoryDealDetail::create([
                            'inventory_general_id'  => $getInventoryDealGeneral_ID->id,
                            'sub_group_id'          => $prod_val->id,
                            'status'                => 1,
                        ]);
                    }
                }
            }
            return response()->json(["status" => 200]);
        } catch (\Exception $e) {
            return response()->json(["status" => 500, "msg" => $e->getMessage()]);
        }
        // 			}else{

        // 			}
    }

    public function updateDeal(Request $request)
    {
        try {
            $count = AddonCategory::whereIn("id", DB::table('inventory_deal_general')->where('inventory_deal_id', $request->inventory_id)->where('group_id', '!=', $request->group_id)->where('status', 1)->pluck('group_id'))->where("status", 1)->where("name", $request->group_name)->count();

            if ($count != 0) {
                return response()->json(["status" => 409, "control" => "group_name_editmd", "msg" => "This " . $request->group_name . " group name is already taken from product " . $request->inventory_name]);
            }

            AddonCategory::where('id', $request->group_id)->update(['status' => 0]);
            Addon::where('addon_category_id', $request->group_id)->update(['status' => 0]);

            $getIdInventory_deal_general = InventoryDealGeneral::where('inventory_deal_id', $request->inventory_id)->where('group_id', $request->group_id)->pluck('id');
            InventoryDealGeneral::where('inventory_deal_id', $request->inventory_id)->where('group_id', $request->group_id)->update(['status' => 0]);
            InventoryDealDetail::where('inventory_general_id', $getIdInventory_deal_general)->update(['status' => 0]);


            $getAddonCategoryId = AddonCategory::create([
                "name"               => $request->group_name,
                "show_website_name"  => $request->group_name,
                "user_id"            => auth()->user()->id,
                "company_id"         => session("company_id"),
                "type"               => $request->group_type,
                "is_required"        => 1,
                "mode"                 => 'groups',
                "addon_limit"        => isset($request->selection_limit) ? $request->selection_limit : 0,
            ]);

            if ($getAddonCategoryId) {
                $getproducts = $request->products;
                $getproductQuantity = $request->product_qty;
                for ($i = 0; $i < count($getproducts); $i++) {
                    $getInventoryName = DB::table('inventory_general')->where('id', $getproducts[$i])->first();
                    Addon::create([
                        "inventory_product_id"   => $prod_val,
                        "name"                   => $getInventoryName->product_name,
                        "quantity"               => $getproductQuantity[$i],
                        "addon_category_id"      => $getAddonCategoryId->id,
                        "user_id"                => auth()->user()->id,
                    ]);
                }

                $getInventoryDealGeneral_ID = InventoryDealGeneral::create([
                    'inventory_deal_id' => $request->inventory_id,
                    'group_id'          => $getAddonCategoryId->id,
                    'status'            => 1,
                    'created_at'        => date("Y-m-d H:i:s"),
                    'updated_at'        => date("Y-m-d H:i:s"),
                ]);

                if ($getInventoryDealGeneral_ID) {
                    $getDealGroup_values = Addon::where('addon_category_id', $getAddonCategoryId->id)->get();
                    foreach ($getDealGroup_values  as $prod_val) {
                        InventoryDealDetail::create([
                            'inventory_general_id'  => $getInventoryDealGeneral_ID->id,
                            'sub_group_id'          => $prod_val->id,
                            'status'                => 1,
                        ]);
                    }
                }
            }
            return response()->json(["status" => 200]);
        } catch (\Exception $e) {
            return response()->json(["status" => 500, "msg" => $e->getMessage()]);
        }
    }

    public function removeDeal(Request $request)
    {
        if (AddonCategory::where('id', $request->group_id)->update(['status' => 0]) && InventoryDealGeneral::where('group_id', $request->group_id)->where('inventory_deal_id', $request->inventid)->update(['status' => 0])) {
            return response()->json(["status" => 200]);
        } else {
            return response()->json(["status" => 500, "msg" => 'Server issue! record is not removed.']);
        }
    }


    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(inventory $inventory, Vendor $vendor, Brand $brand)
    {
        // if(auth()->user()->id == 864){
        // $stocks = DB::select("SELECT * FROM `inventory_stock` WHERE `branch_id` = 219 and product_id IN (SELECT id FROM `inventory_general` where company_id = 74 and department_id = 855)");
        // $branchIds = [237,238,239,240,243,244,245,246,249];
        // foreach($branchIds as $branch){
        // foreach($stocks as $key => $stock){
        // DB::table("inventory_stock")->insert([
        // "grn_id" => $stock->grn_id,
        // "product_id" =>$stock->product_id,
        // "uom" =>$stock->uom,
        // "cost_price" =>$stock->cost_price,
        // "retail_price" =>$stock->retail_price,
        // "wholesale_price" =>$stock->wholesale_price,
        // "discount_price" =>$stock->discount_price,
        // "qty" =>$stock->qty,
        // "balance" =>$stock->balance,
        // "status_id" =>$stock->status_id,
        // "branch_id" =>$branch,
        // "date" => date("Y-m-d H:i:s"),
        // "narration" =>$stock->narration,
        // ]);
        // }
        // }

        // }
        $department = $inventory->department();
        $subdepartment = $inventory->subDepartment();
        $uom = $inventory->uom();
        $branch = $inventory->branch();
        $brandList  = $brand->getBrand();
        $tagsList   = Tag::getTags();
        $attributes  = Attribute::get_attributes();
        $mode = $inventory->getProductMode();
        $vendors = $vendor->getVendors();
        $websites = DB::table("website_details")->where("company_id", session("company_id"))->where("status", 1)->get();
        $totaladdons = AddonCategory::where("company_id", session("company_id"))->where("mode", "addons")->where('status', 1)->get();
        $types = InventoryType::all();
        // 		$extras = DB::table("extra_products")->whereNull("parent")->get();

        // if (Auth::user()->username == 'demoadmin') {
        return view('v2.inventory.create', compact('department', 'subdepartment', 'uom', 'branch', 'mode', 'vendors', 'totaladdons', 'websites', 'brandList', 'tagsList', 'attributes','types'));
        // } else {
        //     return view('Inventory.create', compact('department', 'subdepartment', 'uom', 'branch', 'mode', 'vendors', 'totaladdons', 'websites', 'brandList', 'tagsList'));
        // }
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */


    public function getSubDepart(Request $request)
    {
        $city = DB::table('inventory_sub_department')->where('department_id', $request->id)->get();
        return $city;
    }

    public function getproducts(Request $request, inventory $inventory)
    {
        $result = $inventory->getproductsBySubDepartment($request->id);
        return $result;
    }

    public function getData(Request $request, inventory $inventory, Brand $brand)
    {
        $department = $inventory->department();
        $subdepartment = $inventory->subDepartment();
        $uom = $inventory->uom();
        $branch = $inventory->branch();
        $brandList  = $brand->getBrand();
        $tagsList  = Tag::getTags();
        $data = $inventory->get_details($request->id);
        if(count($data) == 0) {
            Session::flash('error','Record not found!');
            return redirect()->route('invent-list');
         }

        $mode = $inventory->getProductMode();
        $images = $inventory->getImages($request->id);
        $references =  $inventory->getReferences($request->id);
        $prices = $inventory->getpricebyproduct($data[0]->id);
        $websites = DB::table("website_details")->where("company_id", session("company_id"))->where("status", 1)->get();
        $totaladdons = AddonCategory::where("company_id", session("company_id"))->where("mode", "addons")->get();
        $selectedAddons = InventoryAddon::where("product_id", $data[0]->id)->pluck("addon_id");
        // website pe chhupa product (status 3) bhi linked dikhe — warna edit save link tod deta
        $selectedWebsites = WebsiteVisibilityService::formWebsites((int) $data[0]->id);
        $websiteHidden = !empty(WebsiteVisibilityService::hiddenWebsiteIds((int) $data[0]->id));
        $extras = DB::table("extra_products")->whereNull("parent")->get();
        $selectedExtras = DB::table("inventory_extra_products")->where("product_id", $data[0]->id)->pluck("extra_product_id");

        $inventoryBrand = DB::table("inventory_brands")->where("inventory_id", $data[0]->id)->pluck("brand_id");

        $inventoryTags = DB::table("inventory_tags")->where("inventory_id", $data[0]->id)->where("status",1)->pluck("tag_id");
        $inventoryVideo = DB::table("inventory_video")->where("inventory_id", $data[0]->id)->first();
        $selectedVendors = DB::table("vendor_product")->where("product_id", $data[0]->id)->where("status", 1)->pluck("vendor_id");
        $types = InventoryType::all();
        foreach ($references as $refval) {
            $ref[] = $refval->refrerence;
        }
        if (!empty($ref)) {
            $references = implode(",", $ref);
        } else {
            $references = "";
        }

        $websiteType = null;
        if(sizeof($selectedWebsites) != 0 && $websites != null){
            $websiteType = $websites->where('id',$selectedWebsites[0])->first();
            if($websiteType != null){
                 $websiteType = $websiteType->type;
            }
        }

        // if(Auth::user()->username == 'demoadmin'){
        return view('v2.inventory.edit', compact('data', 'department', 'subdepartment', 'uom', 'branch', 'mode', 'images', 'references', 'prices', 'totaladdons', 'selectedAddons', 'websites', 'selectedWebsites','websiteType', 'websiteHidden', 'extras', 'selectedExtras', 'tagsList', 'brandList', 'inventoryBrand', 'inventoryTags','inventoryVideo','types', 'selectedVendors'));

        // }else{
        //  return view('Inventory.edit', compact('data', 'department', 'subdepartment', 'uom', 'branch', 'mode', 'images', 'references', 'prices', 'totaladdons', 'selectedAddons', 'websites', 'selectedWebsites', 'extras', 'selectedExtras', 'tagsList', 'brandList', 'inventoryBrand', 'inventoryTags'));
        // }
    }


    /**
     * Display the specified resource.
     *
     * @param  \App\inventory  $inventory
     * @return \Illuminate\Http\Response
     */
    public function show(inventory $inventory)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \App\inventory  $inventory
     * @return \Illuminate\Http\Response
     */
    public function edit(inventory $inventory) {}

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\inventory  $inventory
     * @return \Illuminate\Http\Response
     */



    public function modify(Request $request)
    {
        $invent = new inventory();
        $websiteMode = null;
        $check = QuickBookSetting::where('company_id', session('company_id'))->count();

        // Check if slug already exists
        if (!empty($request->slug)) {
            $existingSlug = DB::table('inventory_general')
                ->where('slug', $request->slug)
                ->where('company_id', session('company_id'))
                ->where('id', '!=', $request->id)
                ->exists();
            
            if ($existingSlug) {
                return response()->json(['error' => 'Slug already exists with another product.'], 422);
            }
        }

        if ($packError = $this->packUomError($request)) {
            return response()->json(['error' => $packError], 422);
        }
        
        $fields = [
            'company_id'           => session('company_id'),
            'department_id'        => $request->depart,
            'sub_department_id'    => $request->subDepart,
            'priority'             => $request->priority,
            'uom_id'               => $request->uom,
            'cuom'                 => $request->cuom,
            'cuom2'                => $request->filled('cuom2') ? $request->cuom2 : null,
            'weight_qty2'          => $request->filled('weight2') ? $request->weight2 : null,
            'product_mode'         => $request->product_mode,
            'item_code'            => $request->code,
            'product_name'         => $request->name,
            'product_description'  => $request->description,
            'inventory_type_id'  => $request->filled('inventory_type') ? $request->inventory_type : 1,
            'status'               => 1,
            'created_at'           => date('Y-m-d H:s:i'),
            'updated_at'           => date('Y-m-d H:s:i'),
            'weight_qty'           => $request->weight,
            'is_deal'              => (isset($request->is_deal) ? 1 : 0),
            'short_description'    => htmlentities($request->input('sdescription')),
            'details'              => htmlentities($request->details),
            'brand_id'             => $request->brand,
            'actual_image_size'    => isset($request->actual_image_size) ? 1 : 0,
            'meta_title'           => $request->meta_title,
            'meta_description'     => $request->meta_description,
            'product_description_resturant_website'  => $request->product_description_resturant_website,
            'pct_code'  => $request->pctcode,
            'needs_qb_update'  => (($check > 0) ? 1 : 0),
        ];

        // Add slug if provided
        if (!empty($request->slug)) {
            $fields['slug'] = $request->slug;
        }

        // Packing sirf tab update ho jab form ne field bheja ho (purane edit form pe value na mite)
        if ($request->has('pack_uom')) {
            $fields['pack_uom'] = $request->filled('pack_uom') ? $request->pack_uom : null;
            $fields['pack_qty'] = $request->filled('pack_qty') ? $request->pack_qty : null;
        }

        if (!empty($request->get('galleryImage'))) {
            $gallery = explode(',', $request->get('galleryImage'));
            for ($i = 0; $i < count($gallery); $i++) {
                if (File::exists('storage/images/products/' . $gallery[$i])) {
                    File::delete('storage/images/products/' . $gallery[$i]);
                    // DB::table('inventory_images')->where('image',$gallery[$i])->where('item_id',$request->id)->delete();
                }
                DB::table('inventory_images')->where('image', $gallery[$i])->where('item_id', $request->id)->delete();
            }
        }

        if(!empty($request->oldvideo)){
            if (File::exists('storage/video/products/'.$request->oldvideo)) {
                File::delete('storage/video/products/'.$request->oldvideo);
            }
            DB::table('inventory_video')->where('file', $request->oldvideo)->where('inventory_id', $request->id)->delete();
        }

        // if (!empty($request->urlGalleryImage)) {
        //     $gallery = explode(',', $request->get('urlGalleryImage'));
        //     for ($i = 0; $i < count($gallery); $i++) {
        //         Cloudinary::destroy($gallery[$i]);
        //         DB::table('inventory_images')->where('image', $gallery[$i])->where('item_id', $request->id)->delete();
        //     }
        // }

        if (!empty($request->file('image'))) {
            $image = $request->file('image');

            // if (!in_array(session('company_id'),[95, 102, 104]) && !in_array(Auth::user()->username,['demoadmin','fnkhan'])) {

            $request->validate([
                'image' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
            ]);
            // }

            // $imageName = time().'-'.pathinfo($image->getClientOriginalName(), PATHINFO_FILENAME);

            // if (in_array(session('company_id'), [95, 102, 104]) || in_array(Auth::user()->username,['demoadmin','fnkhan'])) { //cloudinary image save fro kashee
            //     $transformationArray = [];

            //     if (!isset($request->actual_image_size)) {
            //         $transformationArray['width']  = 400;
            //         $transformationArray['height'] = 400;
            //         $transformationArray['crop']   = 'scale';
            //     }
            //     $transformationArray['quality']  = 'auto';
            //     $transformationArray['fetch']    = 'auto';

            //     $company_name = DB::table('company')->where('company_id', session('company_id'))->first();

            //     $folder = strtolower(str_replace(' ','',$company_name->name));

            //     // previous image remove
            //     $getPreviousImage = $invent->getPreviousImage($request->id);
            //     if($getPreviousImage != null){

            //          if(!Str::contains($getPreviousImage,$folder)){
            //             $getPreviousImage = $folder.'/'.$getPreviousImage;
            //          }
            //           Cloudinary::destroy($getPreviousImage);

            //           if(File::exists('storage/images/products/'.$getPreviousImage)){
            //               File::delete('storage/images/products/'.$getPreviousImage);
            //          }
            //     }


            //     $imageData = Cloudinary::upload($image->getRealPath(), [
            //                             'public_id'      => strtolower($imageName),
            //                             'folder'         => $folder,
            //                             'transformation' => $transformationArray
            //                         ])->getSecurePath();

            //     $fields['image'] = $folder.'/'.strtolower($imageName);
            //     $fields['url']   = $imageData;

            // } else {
            $transFormation = [];
            if (!isset($request->actual_image_size)) {
                // $transFormation = ['width' => 400, "height" => 400];
            }

            $returnImageValue = $this->uploads($image, "images/products/", "", $transFormation);
            $fields['image']  = $returnImageValue['fileName'];
            // }
        }


        $result = $invent->modify($fields, $request->id);

        $result = $invent->modifyReminder($request->reminder_id, $request->reminder);

        $result = DB::table("inventory_reference")->where("product_id", $request->id)->delete();

        //Inventory References Here
        $ref = explode(",", $request->reference);
        foreach ($ref as $value) {
            DB::table("inventory_reference")->insert([
                "product_id" => $request->id,
                "refrerence" => $value
            ]);
        }

        $prices = $invent->getpricebyproduct($request->id);

        // if ($request->rp != $prices[0]->retail_price || $request->wp != $prices[0]->wholesale_price || $request->op != $prices[0]->online_price || $request->dp != $prices[0]->discount_price)
        // {
        // return $prices;
        $items = [
            'status_id' => 2,
        ];

        $price = $invent->updateprice($prices[0]->price_id, $items);

        //insert new prices
        $items = [
            'cost_price'      => ($request->cost_price != "" ? $request->cost_price : "0.00"),
            'actual_price'    => ($request->ap != "" ? $request->ap : "0.00"),
            'tax_rate'        => ($request->taxrate != "" ? $request->taxrate : "0"),
            'tax_amount'      => ($request->taxamount != "" ? $request->taxamount : "0"),
            'retail_price'    => ($request->rp != "" ?  $request->rp : "0.00"),
            'wholesale_price' => ($request->wp != "" ? $request->wp : "0.00"),
            'online_price'    => ($request->op != "" ? $request->op : "0.00"),
            'discount_price'  => ($request->dp != "" ? $request->dp : "0.00"),
            'product_id'      => $request->id,
            'status_id'       => 1,
        ];
        $price = $invent->insert_pram('inventory_price', $items);
        // }

        $terminals = DB::table("terminal_details")->where("branch_id", session("branch"))->where("status_id", 1)->get();
        foreach ($terminals as $value) {
            $items = [
                "branchId"   => session("branch"),
                "terminalId" => $value->terminal_id,
                "productId"  => $request->id,
                "status"     => 1,
                "date"       => date("Y-m-d"),
                "time"       => date("H:i:s"),
            ];
            DB::table("inventory_download_status")->insert($items);
        }

        $this->saveBranchAvailability($request, (int) $request->id);

        DB::table('vendor_product')->where("product_id", $request->id)->update(['status' => 0]);
        if (!empty($request->vendor)) {
            foreach ($request->vendor as $singleVendor) {
                DB::table('vendor_product')->insert([
                    "vendor_id"  => $singleVendor,
                    "product_id" => $request->id,
                    "status"     => 1,
                ]);
            }
        }

        if (!empty($request->website) && isset($request->showProductWebsite)) {
            // website pe chhupa tha aur wahi website rakhi → chhupa hi rahe (edit save se dobara na dikhe)
            $keepHidden = in_array((int) $request->website, WebsiteVisibilityService::hiddenWebsiteIds((int) $request->id), true);
            WebsiteProduct::where("inventory_id", $request->id)->update(['status' => 0, 'updated_at' => date("Y-m-d H:i:s")]);
            // foreach ($request->website as $website) {
            WebsiteProduct::create([
                "website_id"   => $request->website,
                "inventory_id" => $request->id,
            ] + ($keepHidden ? ["status" => WebsiteVisibilityService::HIDDEN] : []));
            // }
            app(ProductScheduleService::class)->sync([(int) $request->id]); // timing ke bahar → 4
        } else {
            WebsiteProduct::where("inventory_id", $request->id)->update(['status' => 0, 'updated_at' => date("Y-m-d H:i:s")]);
        }

        DB::table('inventory_tags')->where("inventory_id", $request->id)->update(['status'=>0]);
        if (!empty($request->tags)) {
            foreach ($request->tags as $val) {
                DB::table('inventory_tags')->insert([
                    "inventory_id" => $request->id,
                    "tag_id"       => $val,
                    'created_at'   => date("Y-m-d H:i:s")
                ]);
            }
        }

        //Product Gallery
        if (!empty($request->file('prodgallery'))) {
            $count = 1;
            foreach ($request->file('prodgallery') as $val) {
                $prodGallery = $val;
                $imageName   = null;
                // $response    = Image::make($image)
                //     ->save(public_path('storage/images/products/' . $imageName));

                // if (in_array(session('company_id'), [95, 102, 104]) || in_array(Auth::user()->username,['demoadmin','fnkhan'])) { //cloudinary image save fro kashee
                //     $transformationArray = [];
                //     $transformationArray['quality']  = 'auto';
                //     $transformationArray['fetch']    = 'auto';

                //     $company_name = DB::table('company')->where('company_id', session('company_id'))->first();

                //     $folder = strtolower(str_replace(' ','',$company_name->name));

                //     $imageName   = $request->id.time().'-'.$count;

                //     $imageData = Cloudinary::upload($prodGallery->getRealPath(), [
                //                             'public_id'      => strtolower($imageName),
                //                             'folder'         => $folder,
                //                             'transformation' => $transformationArray
                //                         ])->getSecurePath();

                // }else{
                $path = '/images/products/';
                $returnImageValue = $this->uploads($prodGallery, $path);
                $imageName = $returnImageValue['fileName'];
                // }

                if ($imageName != null) {
                    DB::table('inventory_images')->insert([
                        "item_id" => $request->id,
                        "image"   => isset($folder) ? $folder . '/' . strtolower($imageName) : $imageName,
                        "url"     => isset($imageData) ? $imageData : null,
                    ]);

                    $count++;
                }
            }
        }

        //Product video
        if (!empty($request->file('prodvideo'))) {
            $prodVideo     = $request->file('prodvideo');
            $path          = '/video/products/';
            $prodVideoName = $this->uploads($request->file('prodvideo'), $path);

            if (isset($prodVideoName['filename'])) {

                DB::table('inventory_video')->insert([
                    "inventory_id" => $request->id,
                    "file"         => $prodVideoName['filename'],
                    'created_at'   => date("Y-m-d H:i:s")
                ]);
            }
        }


        $this->sendPushNotification($request->code, $request->name, "update");
        //   return redirect()->back();
        return  1;
    }


    public function unLink_websiteProduct(Request $request)
    {

        if (isset($request->website_id) && isset($request->product_id)) {

            if (DB::table('inventory_general')->where('id', $request->product_id)->where('company_id', session('company_id'))->count() == 0) {
                return response()->json('Product not found!', 500);
            }

            if (!WebsiteProduct::where("inventory_id", $request->product_id)->where('website_id', $request->website_id)->update(['status' => 0, 'updated_at' => date("Y-m-d H:i:s")])) {
                return response()->json('Error! this product not unlink to website', 500);
            }

            return response()->json('Success!', 200);
        }

        return response()->json('bad request', 500);
    }

    public function allWebsiteProduct_unlink(Request $request)
    {

        if (isset($request->product_id)) {

            if (DB::table('inventory_general')->whereIn('id', $request->product_id)->where('company_id', session('company_id'))->count() == 0) {
                return response()->json('Product not found!', 500);
            }

            if (!WebsiteProduct::whereIn("inventory_id", $request->product_id)->update(['status' => 0, 'updated_at' => date("Y-m-d H:i:s")])) {
                return response()->json('All product not unlink to website!', 500);
            }

            return response()->json('Success!', 200);
        }

        return response()->json('bad request', 500);
    }

    /** Inventory List → Channels "Website" toggle: linked product ko link tode baghair website pe chhupao / dikhao */
    public function setWebsiteVisibility(Request $request, WebsiteVisibilityService $service)
    {
        $request->validate([
            'id'    => 'required|integer',
            'value' => 'required|in:0,1',
        ]);

        try {
            return response()->json($service->set((int) $request->id, (int) $request->value === 1, (int) session('company_id')));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Inventory List → Channels "In stock" toggle: website pe item dikhe magar "Out of stock" (Website Stock In / Out) */
    public function setWebsiteStock(Request $request, WebsiteStockService $service)
    {
        $request->validate([
            'id'    => 'required|integer',
            'value' => 'required|in:0,1',
        ]);

        try {
            return response()->json($service->set((int) $request->id, (int) $request->value === 1, (int) session('company_id'), (int) session('userid') ?: null));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Products list ka Stock Opening modal: chune hue items, ya (all=1) filters ke saare non-stock */
    public function stockOpeningItems(Request $request, StockOpeningService $opening)
    {
        if (!$opening->allowed()) {
            return response()->json(['message' => 'You do not have permission for Stock Opening.'], 403);
        }
        $request->validate([
            'branch' => 'required|integer',
            'ids'    => 'nullable|array|max:' . StockOpeningService::MAX_LIST,
            'ids.*'  => 'integer',
        ]);
        if (!$opening->branchAllowed((int) $request->branch)) {
            return response()->json(['message' => 'Branch not allowed.'], 403);
        }

        $ids = $request->boolean('all') ? null : (array) $request->input('ids', []);
        if ($ids !== null && empty($ids)) {
            return response()->json(['message' => 'Select at least one product.'], 422);
        }

        return response()->json($opening->items((int) session('company_id'), (int) $request->branch, $ids,
            $request->only(['code', 'name', 'dept', 'sdept', 'rp', 'ref'])));
    }

    /** Stock Opening save — page wala logic (StockOpeningService), pehle se opened items skip */
    public function stockOpeningBulk(Request $request, StockOpeningService $opening)
    {
        if (!$opening->allowed()) {
            return response()->json(['message' => 'You do not have permission for Stock Opening.'], 403);
        }
        $request->validate([
            'branch' => 'required|integer',
            'items'  => 'required|array|min:1|max:' . StockOpeningService::MAX_ITEMS,
        ]);

        try {
            return response()->json($opening->open((int) session('company_id'), (int) $request->branch,
                (array) $request->input('items'), (int) session('userid')));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /** Website timing modal: ek product ki maujooda timing */
    public function getWebsiteTiming(int $id, ProductScheduleService $schedule)
    {
        if (!ProductScheduleService::ready()) {
            return response()->json(['message' => 'Website timing is not set up yet.'], 422);
        }
        $owned = DB::table('inventory_general')->where('id', $id)->where('company_id', session('company_id'))->exists();
        if (!$owned) {
            return response()->json(['message' => 'Product not found.'], 404);
        }

        return response()->json(['slots' => $schedule->slots([$id])[$id] ?? []]);
    }

    /** Website timing save (ek ya kai products); khali slots = timing hatao */
    public function saveWebsiteTiming(Request $request, ProductScheduleService $schedule)
    {
        $request->validate([
            'ids'   => 'required|array|min:1|max:5000',
            'ids.*' => 'integer',
            'slots' => 'present|array',
        ]);

        try {
            $schedule->save($request->input('ids'), $request->input('slots', []), (int) session('company_id'));
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    /**S
     * Remove the specified resource from storage.
     *
     * @param  \App\inventory  $inventory
     * @return \Illuminate\Http\Response
     */
    public function deleteInvent(Request $request, inventory $inventory)
    {
        $result = $inventory->delete_inventory($request->id, $request->status);
        return $result;
    }

    public function multipleActiveInvent(Request $request, inventory $inventory)
    {
        $result = $inventory->multiple_active_inventory($request->inventid);
        return $result;
    }

    public function chk_itemcode_exists(Request $request, inventory $inventory)
    {
        $count = $inventory->chk_itemcode($request->itemcode);
        return $count;
    }

    public function stockopening(inventory $inventory)
    {
        $product = $inventory->getproducts();
        $branches = $inventory->getBranches();
        $uom = $inventory->uom();

        return view('v2.inventory.stockopening', compact('product', 'uom', 'branches'))->With('status', '');
    }

    public function getUOMID(Request $request, inventory $inventory)
    {
        $uom = $inventory->getUOMID($request->id);
        return $uom;
    }

    public function create_stock_opening(Request $request, inventory $inventory, Purchase $purchase, stock $stock)
    {


        $rules = [
            'product' => 'required',
            'branch' => 'required',
            'uom' => 'required',
            'qty' => 'required',
            'cp' => 'required',
        ];
        $this->validate($request, $rules);

        if ($inventory->getCheckByStock($request->product, $request->branch)) {
            session(['status' => 'Product is already openend.']);
            return redirect("stock-opening")->With('status', 'Product is already openend');
        } else {

            $grn = $purchase->getGrn();
            $grn = $grn + 1;
            $gen = [
                'GRN' => "GRN-" . $grn,
                'user_id' => session('userid'),
                'created_at' => date('Y-m-d H:s:i'),
                'updated_at' => date('Y-m-d H:s:i'),
            ];
            $gen_res = $purchase->receiving_general($gen);

            $fields = [
                'GRN' => $gen_res,
                'item_id' => $request->product,
                'qty_rec' => $request->qty,
            ];

            $items = [
                'grn_id' => $gen_res,
                'product_id' => $request->product,
                'uom' => $request->uom,
                'cost_price' => $request->cp,
                'retail_price' => $request->rp,
                'wholesale_price' => $request->wp,
                'discount_price' => $request->dp,
                'qty' => $request->qty,
                'balance' => $request->qty,
                'status_id' => 1,
                'branch_id' =>  $request->branch,
            ] + \Custom_Helper::lotExpiryFields($request->batch_no, $request->expiry_date); // Phase 2.2

            $stock_id = DB::table('purchase_rec_stock_opening')->insertGetId($fields);
            $lastStock = $stock->getLastStock($request->product);
            $stk = empty($lastStock) ? 0 : $lastStock[0]->stock;
            $stk = $stk + $request->qty;


            $report = [
                'date' => date('Y-m-d H:s:i'),
                'product_id' => $request->product,
                'foreign_id' => $stock_id,
                'branch_id' => session('branch'),
                'qty' => $request->qty,
                'stock' => $stk,
                'cost' => $request->cp,
                'retail' => $request->rp,
                'narration' => 'Stock Opening',
            ];

            $stock_report = $stock->stock_report($report);

            if (DB::table('inventory_stock')->insert($items)) {
                session(['status' => '']);
                app(BranchAvailabilityService::class)->warnIfDisabled((int) $request->branch, [(int) $request->product]); // BA.6
                return redirect("stock-opening");
            } else {
                return 0;
            }
        }
    }

    //Upload CSV FILE CODE
    public function uploadInventory(Request $request, inventory $inventory)
    {
        // New products go through the verify-then-confirm import panel; only "Update retail price" keeps the old path below.
        if (!isset($request->update)) {
            return app(InventoryImportController::class)->verify($request);
        }

        $rules = [
            'file' => 'required',
        ];
        $this->validate($request, $rules);

        if ($request->input('submit') != null) {

            $deptandSubdept = $inventory->getDeptandSubDept();

            $file = $request->file('file');

            // File Details
            $filename = $file->getClientOriginalName();
            $extension = $file->getClientOriginalExtension();
            $tempPath = $file->getRealPath();
            $fileSize = $file->getSize();
            $mimeType = $file->getMimeType();

            // Valid File Extensions
            $valid_extension = array("csv", "xlsx");

            // 2MB in Bytes
            $maxFileSize = 5000000; //2097152;

            // Check file extension
            if (in_array(strtolower($extension), $valid_extension)) {

                // Check file size
                if ($fileSize <= $maxFileSize) {

                    // File upload location
                    $location = 'uploads';

                    // Upload file
                    $file->move(public_path('assets/uploads/'), $filename);

                    // Import CSV to Database
                    $filepath = public_path("assets/uploads" . "/" . $filename);

                    // Reading file
                    $file = fopen($filepath, "r");

                    $importData_arr = array();
                    $i = 0;

                    while (($filedata = fgetcsv($file, 1000, ",")) !== FALSE) {
                        $num = count($filedata);

                        //Skip first row (Remove below comment if you want to skip the first row)
                        if ($i == 0) {
                            $i++;
                            continue;
                        }
                        for ($c = 0; $c < $num; $c++) {
                            $importData_arr[$i][] = $filedata[$c];
                        }
                        $i++;
                    } //while bracket closed
                    fclose($file);
                    if (isset($request->update)) {
                        foreach ($importData_arr as $importData) {
                            $result = $inventory->updateProductName($importData[0], $importData[2]);
                            $result = $inventory->findProductByIdInPriceTable($importData[0]);

                            if ($result == true) {
                                $inventory->updateToRetailPrice($importData[0], $importData[3], $importData[4], $importData[5], $importData[6], $importData[7], $importData[8], $importData[9]);
                            }
                        }
                    } else {
                        // Insert to MySQL database
                        foreach ($importData_arr as $importData) {
                            // echo  $importData[1];  exit;
                            $departmentId = "";
                            $subDepartmentId = "";
                            $uomId = "";

                            $departmentCount = DB::table("inventory_department")->where("department_name", $importData[10])->where("company_id", session("company_id"))->count();
                            if ($departmentCount == 0) {
                                $departmentId = DB::table("inventory_department")->insertGetId([
                                    "company_id" => session("company_id"),
                                    "department_name" => $importData[10],
                                    "date" => date("Y-m-d"),
                                    "time" => date("H:i:s"),
                                ]);
                                $departmentId = $departmentId;
                            } else {
                                $departmentId = DB::table("inventory_department")->where("department_name", $importData[10])->where("company_id", session("company_id"))->get();
                                $departmentId = $departmentId[0]->department_id;
                            }

                            $subDepartmentCount = DB::table("inventory_sub_department")->where("department_id", $departmentId)->where("sub_depart_name", $importData[11])->count();
                            if ($subDepartmentCount == 0) {
                                $subDepartmentId = DB::table("inventory_sub_department")->insertGetId([
                                    "department_id" => $departmentId,
                                    "sub_depart_name" => $importData[11],

                                ]);
                                $subDepartmentId = $subDepartmentId;
                            } else {
                                $subDepartmentId = DB::table("inventory_sub_department")->where("department_id", $departmentId)->where("sub_depart_name", $importData[11])->get();
                                $subDepartmentId = $subDepartmentId[0]->sub_department_id;
                            }

                            $uomCount = DB::table("inventory_uom")->where("name", $importData[12])->count();
                            if ($uomCount == 0) {
                                $uomId = DB::table("inventory_uom")->insertGetId([
                                    "name" => $importData[12],

                                ]);
                                $uomId = $uomId;
                            } else {
                                $uomId = DB::table("inventory_uom")->where("name", $importData[12])->get();
                                $uomId = $uomId[0]->uom_id;
                            }

                            $count = DB::table("inventory_general")->where("company_id", session("company_id"))->where("item_code", $importData[0])->count();
                            if ($count == 0) {
                                $insertData = array(
                                    'company_id' => session('company_id'),
                                    'department_id' => $departmentId, //isset($deptandSubdept[0]->departID) ? $deptandSubdept[0]->departID : 0,
                                    'sub_department_id' => $subDepartmentId, //isset($deptandSubdept[0]->sub_department_id) ? $deptandSubdept[0]->sub_department_id : 0,
                                    'uom_id' => $uomId, //1,
                                    'product_mode' => 2,
                                    'item_code' => $importData[0],
                                    'product_name' => $importData[1], // preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $importData[1]), Raza asked to remove this
                                    'product_description' => $importData[2],
                                    'image' => '',
                                    'weight_qty' => 1,
                                    'cuom' => 1,
                                    'status' => 1,
                                    'slug' => strtolower(str_replace(' ', '-', preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $importData[1]))) . "-" . strtolower(Str::random(4)),
                                    'created_at' => date('Y-m-d H:s:i'),
                                    'updated_at' => date('Y-m-d H:s:i')
                                );

                                $result = $inventory->insert($insertData);



                                $inventory->ReminderInsert($result, 0);

                                $prices = [
                                    "actual_price" => $importData[3],
                                    "cost_price" => $importData[3],
                                    "tax_rate" => $importData[4],
                                    "tax_amount" => $importData[5],
                                    "retail_price" => $importData[6],
                                    "wholesale_price" => $importData[7],
                                    "online_price" => $importData[8],
                                    "discount_price" => $importData[9],
                                    "product_id" => $result,
                                    "status_id" => 1,
                                ];

                                $inventory->insert_pram("inventory_price", $prices);
                            }
                        }
                    }
                    Session::flash('message', '1');
                } else {
                    Session::flash('message', '2');
                }
            }

            // Redirect to index
            // return redirect()->action('InventoryController@index');
            return redirect()->route('invent-list');
        }else{
            return 0;
        }
    }

    function setInputEncoding($file)
    {
        $fileContent = file_get_contents($file->path());
        $enc = mb_detect_encoding($fileContent, mb_list_encodings(), true);
        Config::set('excel.imports.csv.input_encoding', $enc);
    }




    public static function convert_from_latin1_to_utf8_recursively($dat)
    {
        if (is_string($dat)) {
            return utf8_encode($dat);
        } elseif (is_array($dat)) {
            $ret = [];
            foreach ($dat as $i => $d) $ret[$i] = self::convert_from_latin1_to_utf8_recursively($d);

            return $ret;
        } elseif (is_object($dat)) {
            foreach ($dat as $i => $d) $dat->$i = self::convert_from_latin1_to_utf8_recursively($d);

            return $dat;
        } else {
            return $dat;
        }
    }



    public function all_invent_remove(Request $request, inventory $inventory)
    {

        $result = $inventory->update_all_inventory_status($request->inventid, $request->statusid);

        if ($result) {
            return 1;
        } else {
            return 0;
        }
    }

    public function all_invent_delete(Request $request, inventory $inventory)
    {

        $result = $inventory->delete_all_inventory($request->inventid);

        if ($result) {
            return 1;
        } else {
            return 0;
        }
    }

    public function update_department(Request $request, inventory $inventory)
    {

        $result = $inventory->update_department($request->inventid, $request->deptId);

        if ($result) {
            return 1;
        } else {
            return 0;
        }
    }

    public function update_sub_department(Request $request, inventory $inventory)
    {

        $result = $inventory->update_sub_department($request->inventid, $request->subdeptId, $request->deptID);

        if ($result) {
            return 1;
        } else {
            return 0;
        }
    }

    public function update_uom(Request $request, inventory $inventory)
    {

        $result = $inventory->update_uom($request->inventid, $request->uomId);

        if ($result) {
            return 1;
        } else {
            return 0;
        }
    }

    public function update_tax(Request $request, inventory $inventory)
    {
        $result = 0;
        $products = $inventory->get_all_product_taxes($request->prev_tax);

        foreach ($products as $product) {
            $newTaxAmount = $product->actual_price * ($request->new_tax / 100);
            $retailPrice = $product->actual_price + $newTaxAmount;
            $result = $inventory->update_single_product_tax($product->price_id, $request->new_tax, $newTaxAmount, $retailPrice);
        }

        if ($result) {
            return 1;
        } else {
            return 0;
        }
    }

    public function get_departments(Request $request, inventory $inventory)
    {

        $result = $inventory->get_departments();

        if ($result) {
            return $result;
        } else {
            return 0;
        }
    }

    public function get_sub_departments(Request $request, inventory $inventory)
    {

        $result = $inventory->get_sub_departments($request->id);

        if ($result) {
            return $result;
        } else {
            return 0;
        }
    }

    public function get_uom(Request $request, inventory $inventory)
    {
        $result = $inventory->get_uom();

        if ($result) {
            return $result;
        } else {
            return 0;
        }
    }

    public function get_taxes(Request $request, inventory $inventory)
    {
        $result = $inventory->get_taxes();

        if ($result) {
            return $result;
        } else {
            return 0;
        }
    }

    public function get_names(Request $request, inventory $inventory)
    {

        $result = $inventory->item_name($request->ids);
        if ($result) {
            return $result;
        } else {
            return 0;
        }
    }

    public function insertnewprice(inventory $inventory, request $request)
    {

        $retail = 0;
        $discount = 0;
        $wholesale = 0;
        $online = 0;

        if ($request->departmentId == "") {

            foreach ($request->productid as $productid) {
                $oldprice = $inventory->getpricebyproduct($productid);
                if ($request->pricemode == 1) {
                    if ($request->rp != "" && $request->rp != 0) {
                        $retail = ($oldprice[0]->retail_price * $request->rp) / 100;
                        $retail = $retail + $oldprice[0]->retail_price;
                    } else {
                        $retail = $oldprice[0]->retail_price;
                    }
                    if ($request->wp != "" && $request->wp != 0) {
                        $wholesale = ($oldprice[0]->wholesale_price * $request->wp) / 100;
                        $wholesale = $wholesale + $oldprice[0]->wholesale_price;
                    } else {
                        $wholesale = $oldprice[0]->wholesale_price;
                    }
                    if ($request->dp != "" && $request->dp != 0) {
                        $discount = ($oldprice[0]->discount_price * $request->dp) / 100;
                        $discount = $discount + $oldprice[0]->discount_price;
                    } else {
                        $discount = $oldprice[0]->discount_price;
                    }
                    if ($request->op != "" && $request->op != 0) {
                        $online = ($oldprice[0]->online_price * $request->op) / 100;
                        $online = $online + $oldprice[0]->online_price;
                    } else {
                        $online = $oldprice[0]->online_price;
                    }

                    //update change status 2
                    $items = [
                        'status_id' => 2,
                    ];
                    $price = $inventory->updateprice($oldprice[0]->price_id, $items);

                    //insert new prices
                    $items = [
                        'retail_price' => $retail,
                        'wholesale_price' => $wholesale,
                        'online_price' => $online,
                        'discount_price' => $discount,
                        'product_id' => $oldprice[0]->product_id,
                        'status_id' => 1,
                    ];
                    $price = $inventory->insert_pram('inventory_price', $items);
                }
                //end if
                else {
                    if ($request->rp != "" && $request->rp != 0) {
                        $retail = $request->rp + $oldprice[0]->retail_price;
                    } else {
                        $retail = $oldprice[0]->retail_price;
                    }
                    if ($request->wp != "" && $request->wp != 0) {
                        $wholesale = $request->wp + $oldprice[0]->wholesale_price;
                    } else {
                        $wholesale = $oldprice[0]->wholesale_price;
                    }
                    if ($request->dp != "" && $request->dp != 0) {
                        $discount = $request->dp + $oldprice[0]->discount_price;
                    } else {
                        $discount = $oldprice[0]->discount_price;
                    }
                    if ($request->op != "" && $request->op != 0) {
                        $online = $request->op + $oldprice[0]->online_price;
                    } else {
                        $online = $oldprice[0]->online_price;
                    }

                    //update change status 2
                    $items = [
                        'status_id' => 2,
                    ];
                    $price = $inventory->updateprice($oldprice[0]->price_id, $items);

                    //insert new prices
                    $items = [
                        'retail_price' => $retail,
                        'wholesale_price' => $wholesale,
                        'online_price' => $online,
                        'discount_price' => $discount,
                        'product_id' => $oldprice[0]->product_id,
                        'status_id' => 1,
                    ];
                    $price = $inventory->insert_pram('inventory_price', $items);
                }
            } // foreach end

        } else {
            $products = DB::table("inventory_general")->where("department_id", $request->departmentId)->where("sub_department_id", $request->subDepartmentId)->where("company_id", session("company_id"))->get();
            foreach ($products as $product) {
                $oldprice = $inventory->getpricebyproduct($product->id);
                if ($request->pricemode == 1) {
                    if ($request->rp != "" && $request->rp != 0) {
                        $retail = ($oldprice[0]->retail_price * $request->rp) / 100;
                        $retail = $retail + $oldprice[0]->retail_price;
                    } else {
                        $retail = $oldprice[0]->retail_price;
                    }
                    if ($request->wp != "" && $request->wp != 0) {
                        $wholesale = ($oldprice[0]->wholesale_price * $request->wp) / 100;
                        $wholesale = $wholesale + $oldprice[0]->wholesale_price;
                    } else {
                        $wholesale = $oldprice[0]->wholesale_price;
                    }
                    if ($request->dp != "" && $request->dp != 0) {
                        $discount = ($oldprice[0]->discount_price * $request->dp) / 100;
                        $discount = $discount + $oldprice[0]->discount_price;
                    } else {
                        $discount = $oldprice[0]->discount_price;
                    }
                    if ($request->op != "" && $request->op != 0) {
                        $online = ($oldprice[0]->online_price * $request->op) / 100;
                        $online = $online + $oldprice[0]->online_price;
                    } else {
                        $online = $oldprice[0]->online_price;
                    }

                    //update change status 2
                    $items = [
                        'status_id' => 2,
                    ];
                    $price = $inventory->updateprice($oldprice[0]->price_id, $items);

                    //insert new prices
                    $items = [
                        'retail_price' => $retail,
                        'wholesale_price' => $wholesale,
                        'online_price' => $online,
                        'discount_price' => $discount,
                        'product_id' => $oldprice[0]->product_id,
                        'status_id' => 1,
                    ];
                    $price = $inventory->insert_pram('inventory_price', $items);
                }
                //end if
                else {
                    if ($request->rp != "" && $request->rp != 0) {
                        $retail = $request->rp + $oldprice[0]->retail_price;
                    } else {
                        $retail = $oldprice[0]->retail_price;
                    }
                    if ($request->wp != "" && $request->wp != 0) {
                        $wholesale = $request->wp + $oldprice[0]->wholesale_price;
                    } else {
                        $wholesale = $oldprice[0]->wholesale_price;
                    }
                    if ($request->dp != "" && $request->dp != 0) {
                        $discount = $request->dp + $oldprice[0]->discount_price;
                    } else {
                        $discount = $oldprice[0]->discount_price;
                    }
                    if ($request->op != "" && $request->op != 0) {
                        $online = $request->op + $oldprice[0]->online_price;
                    } else {
                        $online = $oldprice[0]->online_price;
                    }

                    //update change status 2
                    $items = [
                        'status_id' => 2,
                    ];
                    $price = $inventory->updateprice($oldprice[0]->price_id, $items);

                    //insert new prices
                    $items = [
                        'retail_price' => $retail,
                        'wholesale_price' => $wholesale,
                        'online_price' => $online,
                        'discount_price' => $discount,
                        'product_id' => $oldprice[0]->product_id,
                        'status_id' => 1,
                    ];
                    $price = $inventory->insert_pram('inventory_price', $items);
                }
            }
        }

        return 1;
    }

    public function stockadjustment_show(inventory $inventory, request $request, stock $stock)
    {
        // Band branch me adjustment nahi (getBranches reports me bhi chalta hai, isliye filter sirf yahan)
        $branches = $stock->getBranches()->where('status_id', 1)->values();
        $departments = $inventory->department();
        return view('v2.inventory.stockadjustment', compact('branches', 'departments'));
    }

    // Stock Adjustment: department chunne pe uske active sub-departments (sirf apni company ke)
    public function stockAdjustmentSubDepartments(Request $request)
    {
        return DB::table('inventory_sub_department as s')
            ->join('inventory_department as d', 'd.department_id', '=', 's.department_id')
            ->where('d.company_id', session('company_id'))
            ->where('s.department_id', (int) $request->department)
            ->where('s.status', 1)
            ->orderBy('s.sub_depart_name')
            ->get(['s.sub_department_id', 's.sub_depart_name']);
    }

    // Branch Availability: Inventory List → Bulk Actions (sirf Admin / Sub-Admin)
    public function branchAvailabilityBulk(Request $request, BranchAvailabilityService $service)
    {
        if (!in_array((int) session('roleId'), [2, 17], true)) {
            return response()->json(['message' => 'Only Admin / Sub-Admin can change branch availability.'], 403);
        }
        try {
            $result = $service->bulk(
                (int) session('company_id'),
                (array) $request->input('ids', []),
                (string) $request->input('mode', ''),
                (array) $request->input('branches', []),
                auth()->id()
            );
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    // Branch Availability: product form ka section (sirf Admin / Sub-Admin, sirf jab form me section tha)
    private function saveBranchAvailability(Request $request, int $productId): void
    {
        if (!$request->filled('branch_availability') || !in_array((int) session('roleId'), [2, 17], true)
            || !BranchAvailabilityService::ready()) {
            return;
        }
        app(BranchAvailabilityService::class)->setForProduct(
            (int) session('company_id'),
            $productId,
            (array) $request->input('available_branches', []),
            auth()->id()
        );
    }

    // Packing UOM (stock Unit Measure me, Carton sirf entry/display) aur purana conversion (weight_qty > 1) ek product pe saath nahi chal sakte
    private function packUomError(Request $request)
    {
        if (!$request->filled('pack_uom') && !$request->filled('pack_qty')) {
            return null;
        }
        if (!$request->filled('pack_uom') || (float) $request->pack_qty <= 1) {
            return 'Packing UOM ke saath Packing Qty 1 se zyada honi chahiye.';
        }
        if ($request->pack_uom == $request->uom) {
            return 'Packing UOM aur Unit Measure same nahi ho sakte.';
        }
        if ((float) $request->weight > 1 && $request->cuom != $request->uom) {
            return 'Packing UOM tab hi lag sakta hai jab Weight | Qty conversion 1 ho (stock Unit Measure me rehta hai).';
        }

        return null;
    }

    public function getstock_value(inventory $inventory, request $request)
    {
        $branch = ((session('roleId') == 17 or session('roleId') == 2) ? $request->branch : session('branch'));
        $stock = $inventory->getstock_value($request->productid, $branch);

        // Product ki teeno UOM aur conversions, taake page kisi bhi UOM me qty le sake
        $uom = DB::table('inventory_general as g')
            ->leftJoin('inventory_uom as u', 'u.uom_id', '=', 'g.uom_id')
            ->leftJoin('inventory_uom as cu', 'cu.uom_id', '=', 'g.cuom')
            ->leftJoin('inventory_uom as cu2', 'cu2.uom_id', '=', 'g.cuom2')
            ->leftJoin('inventory_uom as pu', 'pu.uom_id', '=', 'g.pack_uom')
            ->where('g.id', $request->productid)
            ->select('g.weight_qty', 'g.weight_qty2', 'u.name as uom_name', 'cu.name as cuom_name', 'cu2.name as cuom2_name', 'g.pack_qty', 'pu.name as pack_uom_name')
            ->first();
        if (!empty($stock) && $uom) {
            foreach ((array) $uom as $key => $value) {
                $stock[0]->$key = $value;
            }
        }
        return $stock;
    }

    public function getgrns(inventory $inventory, request $request)
    {
        $branch = ((session('roleId') == 17 or session('roleId') == 2) ? $request->branch : session('branch'));
        $stock = $inventory->getgrns($request->productid, $branch);
        return $stock;
    }


    public function update_stockadjustment(inventory $inventory, request $request, stock $stockApp)
    {
        $data = [
            'sign' => '-',
            'stock_ids' => array_values(array_filter((array) $request->stockid)),
            'qty' => abs((float) $request->qty),
            'narration' => (string) $request->narration,
            'user_id' => session('userid'),
        ];
        $applier = app(\App\Services\Inventory\StockAdjustmentApplier::class);

        // Phase 2.4: approval rule lage to stock abhi nahi ghatta
        $lot = $data['stock_ids'] ? DB::table('inventory_stock')->whereIn('stock_id', $data['stock_ids'])->first(['product_id', 'branch_id']) : null;
        if ($lot && $data['qty'] > 0) {
            $approval = app(\App\Services\Approvals\ApprovalService::class);
            $value = $applier->negativeValue($data['stock_ids'], $data['qty']);
            if ($role = $approval->approverFor((int) session('company_id'), 'stock_adjustment', (int) $lot->branch_id, $value, (int) session('roleId'))) {
                $product = DB::table('inventory_general')->where('id', $lot->product_id)->value('product_name');
                $approval->request((int) session('company_id'), 'stock_adjustment', (int) $lot->branch_id, $value, $role, null,
                    'Stock -' . $data['qty'] . ' ' . $product . ($request->narration ? ' — ' . $request->narration : ''), $data, session('userid'));
                return response()->json(['approval' => 'pending', 'message' => 'Sent for approval. Stock will be removed once it is approved.']);
            }
        }

        try {
            $applier->negative($data);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return 1;
    }

    // $qty signed hai: minus = stock hata, reports isay stock me jodti hain
    function stockreport(stock $stockApp, $productid, $stockid, $qty, $cp, $rp, $narration, $branchId = null)
    {
        $lastStock = $stockApp->getLastStock($productid);
        $stk = empty($lastStock) ? 0 : $lastStock[0]->stock;
        $stk = $stk + $qty;

        //after that stock report table main insert
        $report = [
            'date' => date('Y-m-d H:s:i'),
            'product_id' => $productid,
            'foreign_id' => $stockid,
            'branch_id' => $branchId ?? session('branch'),
            'qty' => $qty,
            'stock' => $stk,
            'cost' => $cp,
            'retail' => $rp,
            'narration' => "(Stock Adjustment) " . $narration,
            'adjustment_mode' => "0", // 0 for negative

        ];
        $stock_report = $stockApp->stock_report($report);
    }

    function getDeleteImage(Request $request, inventory $inventory)
    {
        if (DB::table("inventory_images")->where('id', $request->id)->delete()) {
            $image_path = public_path('assets/images/products/' . $request->image);  // Value is not URL but directory file path
            if ($request->image != "") {
                unlink($image_path);
                return 1;
            } else {
                return 0;
            }
        } else {
            return 0;
        }
    }

    function creategrnadjustmnet(Request $request, inventory $inventory, Purchase $purchase, stock $stock)
    {
        // Ek hi branch: lot, stock report aur POS sync teeno me (pehle report row session branch me ja rahi thi)
        $canSelectBranch = session('roleId') == 17 || session('roleId') == 2;
        $branchId = ($canSelectBranch && !empty($request->branch)) ? $request->branch : session('branch');

        $branchActive = DB::table('branch')
            ->where('branch_id', $branchId)
            ->where('company_id', session('company_id'))
            ->where('status_id', 1)
            ->exists();
        if (!$branchActive) {
            return response()->json(['message' => 'Selected branch is inactive. Please reload the page and select an active branch.'], 422);
        }

        $data = [
            'sign' => '+',
            'product_id' => (int) $request->productid,
            'qty' => (float) $request->qty,
            'amount' => $request->amount,
            'narration' => (string) $request->narration,
            'branch_id' => (int) $branchId,
            'batch_no' => $request->batch_no,
            'expiry_date' => $request->expiry_date,
            'user_id' => session('userid'),
        ];

        // Phase 2.4: company ka approval rule lage to stock abhi nahi badalta — request ban kar Approvals me jati hai
        $approval = app(\App\Services\Approvals\ApprovalService::class);
        $value = (float) $request->qty * (float) $request->amount;
        if ($role = $approval->approverFor((int) session('company_id'), 'stock_adjustment', (int) $branchId, $value, (int) session('roleId'))) {
            $product = DB::table('inventory_general')->where('id', $request->productid)->value('product_name');
            $approval->request((int) session('company_id'), 'stock_adjustment', (int) $branchId, $value, $role, null,
                'Stock +' . (float) $request->qty . ' ' . $product . ($request->narration ? ' — ' . $request->narration : ''), $data, session('userid'));
            return response()->json(['approval' => 'pending', 'message' => 'Sent for approval. Stock will be added once it is approved.']);
        }

        app(\App\Services\Inventory\StockAdjustmentApplier::class)->positive($data);
        return 1;
    }

    public function exportCsv(Request $request, inventory $inventory)
    {
        $fileName = 'stock_opening.csv';
        $tasks = $inventory->getStockInventory(session("company_id"));


        $headers = array(
            "Content-type"        => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        );

        $columns = array('S.No', 'Name', 'Cost', 'Qty', 'Item Code');

        $callback = function () use ($tasks, $columns) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM so Excel opens Urdu/Arabic text correctly instead of mojibake
            fwrite($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, $columns);

            foreach ($tasks as $task) {
                $row['S.No']  = $task->id;
                $row['Name']    = $task->product_name;
                $row['Cost']  = 0;
                $row['Qty']  = 0;
                $row['Item Code']  = $task->item_code;

                fputcsv($file, array($row['S.No'], $row['Name'], $row['Cost'], $row['Qty'], $row['Item Code']));
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function exportInventoryRetailPriceUpdateCsv(Request $request, inventory $inventory)
    {
        $fileName = 'product-price-list.csv';
        $tasks = $inventory->getInventoryListForRetailPriceUpdate(session("company_id"));

        $headers = array(
            "Content-type"        => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        );

        $columns = array('Product Id', 'Product Code', 'Product Name', 'Actual Price', 'Tax Rate', 'Tax Amount', 'Retail Price', 'Wholesale Price', 'Online Price', 'Discount Price'); //, 'Product Description'

        $callback = function () use ($tasks, $columns) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM so Excel opens Urdu/Arabic text correctly instead of mojibake
            fwrite($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, $columns);

            foreach ($tasks as $task) {
                $row['productID']  = $task->productID;
                $row['ItemCode']    = $task->ItemCode;
                $row['Name']  = $task->ItemName;
                // $row['Description']  = $task->Description;
                $row['actual_price']  = $task->actual_price;
                $row['tax_rate']  = $task->tax_rate;
                $row['tax_amount']  = $task->tax_amount;
                $row['RetailPrice']  = $task->RetailPrice;
                $row['wholesale_price']  = $task->wholesale_price;
                $row['online_price']  = $task->online_price;
                $row['discount_price']  = $task->discount_price;
                //, $row['Description']
                fputcsv($file, array($row['productID'], $row['ItemCode'], $row['Name'], $row['actual_price'], $row['tax_rate'], $row['tax_amount'], $row['RetailPrice'], $row['wholesale_price'], $row['online_price'], $row['discount_price']));
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function exportSampleInventoryCsv(Request $request, inventory $inventory)
    {
        $fileName = 'sample-inventory-list.csv';
        $tasks = $inventory->getInventoryListForRetailPriceUpdate(session("company_id"));

        $headers = array(
            "Content-type"        => "text/csv; charset=UTF-8",
            "Content-Disposition" => "attachment; filename=$fileName",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        );

        $columns = array('Product Code', 'Product Name', 'Product Description', 'Actual Price', 'Tax Rate', 'Tax Amount', 'Retail Price', 'Wholesale Price', 'Online Price', 'Discount Price', 'Department', 'Sub Department', 'Unit'); //, 'Product Description'

        $callback = function () use ($tasks, $columns) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM so Excel opens Urdu/Arabic text correctly instead of mojibake
            fwrite($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($file, $columns);

            for ($i = 0; $i < 2; $i++) {
                $row['ItemCode']    = "1001";
                $row['Name']  = "LCD";
                $row['Description']  = "This is the uploaded product from csv";
                $row['actual_price']  = "500";
                $row['tax_rate']  = "0";
                $row['tax_amount']  = "0";
                $row['RetailPrice']  = "500";
                $row['wholesale_price']  = "0";
                $row['online_price']  = "0";
                $row['discount_price']  = "0";
                $row['department']  = "General";
                $row['sub_department']  = "General";
                $row['unit']  = "Unit";
                fputcsv($file, array($row['ItemCode'], $row['Name'], $row['Description'], $row['actual_price'], $row['tax_rate'], $row['tax_amount'], $row['RetailPrice'], $row['wholesale_price'], $row['online_price'], $row['discount_price'], $row['department'], $row['sub_department'], $row['unit']));
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    //Upload STOCK OPENING CSV
    public function uploadStockCsv(Request $request, inventory $inventory, purchase $purchase, stock $stock)
    {
        $rules = [
            'file' => 'required',
        ];

        $this->validate($request, $rules);

        if ($request->input('submit') != null) {

            $deptandSubdept = $inventory->getDeptandSubDept();

            $file = $request->file('file');

            // File Details
            $filename = $file->getClientOriginalName();
            $extension = $file->getClientOriginalExtension();
            $tempPath = $file->getRealPath();
            $fileSize = $file->getSize();
            $mimeType = $file->getMimeType();

            // Valid File Extensions
            $valid_extension = array("csv", "xlsx");

            // 2MB in Bytes
            $maxFileSize = 2097152;

            // Check file extension
            if (in_array(strtolower($extension), $valid_extension)) {

                // Check file size
                if ($fileSize <= $maxFileSize) {

                    // File upload location
                    $location = 'uploads';

                    // Upload file
                    $file->move(public_path('assets/uploads/'), $filename);

                    // Import CSV to Database
                    $filepath = public_path("assets/uploads" . "/" . $filename);

                    // Reading file
                    $file = fopen($filepath, "r");

                    $importData_arr = array();
                    $i = 0;

                    while (($filedata = fgetcsv($file, 1000, ",")) !== FALSE) {
                        $num = count($filedata);

                        //Skip first row (Remove below comment if you want to skip the first row)
                        if ($i == 0) {
                            $i++;
                            continue;
                        }
                        for ($c = 0; $c < $num; $c++) {
                            $importData_arr[$i][] = $filedata[$c];
                        }
                        $i++;
                    } //while bracket closed
                    fclose($file);

                    // Insert to MySQL database
                    foreach ($importData_arr as $importData) {
                        if ($importData[3] > 0) {


                            //grn ban rahi ha
                            $grn = $purchase->getGrn();
                            $grn = $grn + 1;
                            $gen = [
                                'GRN' => "GRN-" . $grn,
                                'user_id' => session('userid'),
                                'created_at' => date('Y-m-d H:s:i'),
                                'updated_at' => date('Y-m-d H:s:i'),
                            ];
                            $gen_res = $purchase->receiving_general($gen);

                            //grn stock adjustment insert
                            $fields = [
                                'GRN' => $gen_res,
                                'item_id' => $importData[0],
                                'qty_rec' => $importData[3],
                            ];

                            $stock_id = $inventory->insertgeneral('purchase_rec_stock_adjustment', $fields);

                            //get uom here
                            $um = $inventory->getproductdetails($importData[0]);

                            $items = [
                                'grn_id' => $gen_res,
                                'product_id' => $importData[0],
                                'uom' => $um[0]->uom_id,
                                'cost_price' => $importData[2],
                                'retail_price' => "0.00",
                                'wholesale_price' => "0.00",
                                'discount_price' => "0.00",
                                'qty' => $importData[3],
                                'balance' => $importData[3],
                                'status_id' => 1,
                                'branch_id' => session('branch'),
                            ];

                            //                      //insert stock table
                            $stockadd = $inventory->insertgeneral('inventory_stock', $items);

                            //get last stock from stock report
                            $lastStock = $stock->getLastStock($request->productid);
                            $stk = $lastStock == "" ? 0 : $lastStock[0]->stock;
                            $stk = $stk + $importData[3];

                            //stock report k table main insert
                            $items = [
                                'date' => date('Y-m-d H:s:i'),
                                'product_id' => $importData[0],
                                'foreign_id' => $stockadd,
                                'branch_id' => session('branch'),
                                'qty' => $importData[3],
                                'stock' => $stk,
                                'cost' => $importData[2],
                                'retail' => "0.00",
                                'narration' => "Stock Openend from csv file",
                                'adjustment_mode' => "1", // 1 for positive

                            ];
                            $result = $inventory->insertgeneral('inventory_stock_report_table', $items);
                        }
                    }

                    Session::flash('message', '1');
                } else {
                    Session::flash('message', '2');
                }
            }

            // Redirect to index
            return redirect()->route('invent-list');
        }
    }

    public function test(Request $request, inventory $inventory)
    {
        $string = "123";
        if (preg_match('~[0-9]+~', $string)) {
            return 1;
        } else {
            return 0;
        }
        // $result = DB::table("inventory_general")->where("company_id",9)->get();
        // foreach($result as $value){
        // $slug = "";
        // $slug = strtolower(str_replace(' ', '-', $value->product_name)) . "-" . strtolower(Str::random(4));
        // DB::table("inventory_general")->where("id",$value->id)->update(["slug" => $slug]);
        // }
    }

    public function displayInventory(Request $request, inventory $inventory)
    {
        $main = $inventory->displayInventory($request->code, $request->name, $request->depart, $request->sdepart, $request->status);
        return view('v2.inventory.display', compact('main'));
    }

    public function fetch_data(Request $request, inventory $inventory)
    {
        $main = $inventory->displayInventory($request->code, $request->name, $request->depart, $request->sdepart, $request->status);
        return view('v2.partials.inventory_table', compact('main'))->render();
    }

    public function changeInventoryStatus(Request $request)
    {
        if ($request->table == "inventory") {
            $count = DB::table("inventory_general")->where("id", $request->id)->count();
            if ($count == 1) {
                if ($request->columnname == "pos") {
                    DB::table("inventory_general")->where("id", $request->id)->update(["isPos" => $request->value]);
                    return $this->setNotification("inventory", $request->id);
                } else if ($request->columnname == "hide") {
                    DB::table("inventory_general")->where("id", $request->id)->update(["isHide" => $request->value]);
                    return $this->setNotification("inventory", $request->id);
                } else {
                    DB::table("inventory_general")->where("id", $request->id)->update(["isOnline" => $request->value]);
                    return $this->setNotification("inventory", $request->id);
                }
            } else {
                return 2;
            }
        } else {
            $count = DB::table("pos_products_gen_details")->where("pos_item_id", $request->id)->count();
            if ($count == 1) {
                if ($request->columnname == "pos") {
                    DB::table("pos_products_gen_details")->where("pos_item_id", $request->id)->update(["isPos" => $request->value]);
                    return $this->setNotification("pos", $request->id);
                } else if ($request->columnname == "hide") {
                    DB::table("pos_products_gen_details")->where("pos_item_id", $request->id)->update(["isHide" => $request->value]);
                    return $this->setNotification("pos", $request->id);
                } else {
                    DB::table("pos_products_gen_details")->where("pos_item_id", $request->id)->update(["isOnline" => $request->value]);
                    return $this->setNotification("pos", $request->id);
                }
            } else {
                return 2;
            }
        }
    }

    public function setNotification($mode, $id)
    {
        if ($mode == "pos") {
            $posData = DB::table("pos_products_gen_details")->where("pos_item_id", $id)->get();
            $message = "ID" . $id . ",IP" . $posData[0]->isPos . ",IO" . $posData[0]->isOnline . ",H" . $posData[0]->isHide;
            return $this->sendPushNotificationForPermission($posData, "pos", $message);
        }

        if ($mode == "inventory") {
            $inventoryData = DB::table("inventory_general")->where("id", $id)->get();
            $message = "ID" . $id . ",IP" . $inventoryData[0]->isPos . ",IO" . $inventoryData[0]->isOnline . ",H" . $inventoryData[0]->isHide;
            return $this->sendPushNotificationForPermission($inventoryData, "inventory", $message);
        }
    }

    public function sendPushNotificationForPermission($code, $mode, $funMessage)
    {

        $message = $funMessage;
        $body = "Item " . ($mode == "pos" ? $code[0]->item_name : $code[0]->product_name) . " " . ($code[0]->isPos == 0 ? "Deactivated" : "Activated");
        $tokens = array();
        $result = DB::select("SELECT branch_name,b.name as company FROM `branch` INNER Join company b on b.company_id = branch.company_id where branch.company_id = ? and branch_id = ?", [session("company_id"), session("branch")]);
        $title = "Item On/Off";
        $firebaseToken = DB::table("terminal_details")->where("branch_id", session("branch"))->whereNotNull("device_token")->get("device_token"); //["cZIiT3EPTAKce8s8lPHTkZ:APA91bH0a0zModJDvMjwLmeMIqHNfyLriX1m2EWV9BI157KY6DtxsfWPDo-mYjl-Qh92dyfjU0Q0BM_HeXykZp6xy3LxoOxZmeLIxyBTimnfsCVIOuM0PBE8j53EV-_AWi6CVMOJIDMH"];//User::whereNotNull('device_token')->pluck('device_token')->all();
        // return $firebaseToken;
        foreach ($firebaseToken as $token) {
            array_push($tokens, $token->device_token);
        }


        $SERVER_API_KEY = 'AAAATXdhnIk:APA91bHFZZbCubOgnG3dihDVsqFbwGGQaBpC6f7BPFMnvpntpOOY88ysAEVAT2puQvdng3Xkd8j4HNVWFp1FQ2rHEe9g3Cv6nSZ7oeMsQtSh2GrJYNIxGHeogmen7TSPqRWHJxrG4QF_';

        $server_api_key_mobile = 'AAAA2dlOr6s:APA91bHGDpYDSZWI0LotnIYZUTpOTA9lLS56jsyB-2hq6Fsq6l0OPBoMYFqePTAbteVFawWzdyZOfMowMf-j8LBL8xJefdnpb_pZRVQHzu5rXykkdLBfPJgcr8gmPhPBDlXMWJy_-uv2';

        $data = [
            "registration_ids" => $tokens,
            "notification" => [
                "title" => "Item Activated or Deactivated",
                "body" => $body,
                "icon" => "https://retail.sabsoft.com.pk/assets/images/Sabify72.png",
                "content_available" => true,
                "priority" => "high",
                // "click_action" => ,
            ],
            "data" => [
                "par1" => $message,
            ],
        ];
        $dataString = json_encode($data);

        $headers = [
            'Authorization: key=' . $SERVER_API_KEY,
            'Content-Type: application/json',
        ];

        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, 'https://fcm.googleapis.com/fcm/send');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $dataString);

        $headers1 = [
            'Authorization: key=' . $server_api_key_mobile,
            'Content-Type: application/json',
        ];

        $chs = curl_init();

        curl_setopt($chs, CURLOPT_URL, 'https://fcm.googleapis.com/fcm/send');
        curl_setopt($chs, CURLOPT_POST, true);
        curl_setopt($chs, CURLOPT_HTTPHEADER, $headers1);
        curl_setopt($chs, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($chs, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($chs, CURLOPT_POSTFIELDS, $dataString);

        $responseOne = curl_exec($chs);
        $response = curl_exec($ch);
        // return json_encode($responseOne).json_encode($response);
    }

    public function sendPushNotification($code, $name, $status)
    {
        $statusmessage = ($status == "update" ? "updated" : "added");
        $message = "Item Code  # " . $code . " (" . $name . ")  has been " . $statusmessage . "";
        $tokens = array();
        $result = DB::select("SELECT branch_name,b.name as company FROM `branch` INNER Join company b on b.company_id = branch.company_id where branch.company_id = ? and branch_id = ?", [session("company_id"), session("branch")]);
        $title = ucwords($result[0]->company) . " (" . ucwords($result[0]->branch_name) . ")";
        $firebaseToken = DB::table("terminal_details")->where("branch_id", session("branch"))->whereNotNull("device_token")->get("device_token"); //["cZIiT3EPTAKce8s8lPHTkZ:APA91bH0a0zModJDvMjwLmeMIqHNfyLriX1m2EWV9BI157KY6DtxsfWPDo-mYjl-Qh92dyfjU0Q0BM_HeXykZp6xy3LxoOxZmeLIxyBTimnfsCVIOuM0PBE8j53EV-_AWi6CVMOJIDMH"];//User::whereNotNull('device_token')->pluck('device_token')->all();
        foreach ($firebaseToken as $token) {
            array_push($tokens, $token->device_token);
        }

        $SERVER_API_KEY = 'AAAATXdhnIk:APA91bHFZZbCubOgnG3dihDVsqFbwGGQaBpC6f7BPFMnvpntpOOY88ysAEVAT2puQvdng3Xkd8j4HNVWFp1FQ2rHEe9g3Cv6nSZ7oeMsQtSh2GrJYNIxGHeogmen7TSPqRWHJxrG4QF_';

        $server_api_key_mobile = 'AAAA2dlOr6s:APA91bHGDpYDSZWI0LotnIYZUTpOTA9lLS56jsyB-2hq6Fsq6l0OPBoMYFqePTAbteVFawWzdyZOfMowMf-j8LBL8xJefdnpb_pZRVQHzu5rXykkdLBfPJgcr8gmPhPBDlXMWJy_-uv2';

        $data = [
            "registration_ids" => $tokens,
            "notification" => [
                "title" => "Inventory Updated",
                "body" => "New set of Inventory is been updated",
                "icon" => "https://retail.sabsoft.com.pk/assets/images/Sabify72.png",
                "content_available" => true,
                "priority" => "high",
                // "click_action" => ,
            ],
            // "data" => [
            // "id" => $code,
            // "name" => $name,
            // ],
        ];
        $dataString = json_encode($data);

        $headers = [
            'Authorization: key=' . $SERVER_API_KEY,
            'Content-Type: application/json',
        ];

        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, 'https://fcm.googleapis.com/fcm/send');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $dataString);

        $headers1 = [
            'Authorization: key=' . $server_api_key_mobile,
            'Content-Type: application/json',
        ];

        $chs = curl_init();

        curl_setopt($chs, CURLOPT_URL, 'https://fcm.googleapis.com/fcm/send');
        curl_setopt($chs, CURLOPT_POST, true);
        curl_setopt($chs, CURLOPT_HTTPHEADER, $headers1);
        curl_setopt($chs, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($chs, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($chs, CURLOPT_POSTFIELDS, $dataString);

        curl_exec($chs);
        $response = curl_exec($ch);

        return 1; //json_encode($response);
    }

    public function get_product_names(Request $request, inventory $inventory)
    {

        $result = $inventory->searchProductByNameAndItemCode($request->q, $request->department, $request->sub_department);

        if ($result) {
            return response()->json(array('items' => $result));
        } else {
            return 0;
        }
    }

    public function assignProductToVendors(Request $request, Vendor $vendor)
    {

        foreach ($request->vendors as $vendorValue) {

            $check = $vendor->check_product_by_vendor($vendorValue, $request->productId);
            if ($check == 0) {
                $items[] = [
                    'vendor_id' => $vendorValue,
                    'product_id' => $request->productId,
                ];
            }
        }

        $result = (!empty($items) ? $vendor->insert_into_vendor_product($items, 1) : 0);

        if ($result == 1) {
            return true;
        } else {
            return false;
        }
    }

    public function sunmiCloud(Request $request)
    {
        $inventoryIds = collect((array) $request->input('inventory', []))
            ->filter(function ($id) {
                return !empty($id);
            })
            ->map(function ($id) {
                return (int) $id;
            })
            ->unique()
            ->values();

        if ($inventoryIds->isEmpty()) {
            return response('[]', 200)->header('Content-Type', 'text/plain');
        }

        $products = DB::table('inventory_general')
            ->whereIn('inventory_general.id', $inventoryIds)
            ->select(
                'inventory_general.id',
                'inventory_general.item_code',
                'inventory_general.product_name'
            )
            ->selectSub(function ($query) {
                $query->from('inventory_price')
                    ->select('retail_price')
                    ->whereColumn('product_id', 'inventory_general.id')
                    ->where('status_id', 1)
                    ->limit(1);
            }, 'price')
            ->selectSub(function ($query) {
                $query->from('inventory_uom')
                    ->select('name')
                    ->whereColumn('uom_id', 'inventory_general.uom_id')
                    ->limit(1);
            }, 'unit')
            ->get()
            ->map(function ($product) {
                return [
                    'id' => $product->id,
                    'name' => $product->product_name,
                    'bar_code' => $product->item_code,
                    'unit' => $product->unit,
                    'price' => $product->price,
                ];
            })
            ->values();

        return response($products->toJson(), 200)->header('Content-Type', 'text/plain');
    }


    // -----------------------------------------------------------------
    // 	Inventroy variable product
    // -----------------------------------------------------------------

    public function createVariableProduct(Request $request, inventory $inventory, posProducts $posProducts)
    {
        $where = ['id' => $request->id, 'status' => 1];
        $check_exists =  $inventory->check_exists($where); //DB::table('inventory_general')->where('id',$request->id)->count();

        if ($check_exists == null) {
            Session::flash('error', 'Product not found');
            return redirect()->route('invent-list');
        }

        $totalvariation      = AddonCategory::where("company_id", session("company_id"))->where("mode", "variations")->where('status', 1)->get();
        $inventoryVariations = InventoryVariation::whereIn('inventory_variations.product_id', DB::table('pos_products_gen_details')->where('branch_id', session('branch'))->where('product_id', $request->id)->pluck('pos_item_id'))
            ->where('inventory_variations.status', 1)
            ->join('addon_categories', 'addon_categories.id', 'inventory_variations.variation_id')
            ->join('pos_products_gen_details', 'pos_products_gen_details.pos_item_id', 'inventory_variations.product_id')
            ->select('inventory_variations.*', 'addon_categories.name', 'addon_categories.type', 'addon_categories.priority', 'addon_categories.is_required', 'addon_categories.addon_limit', 'pos_products_gen_details.item_name')
            ->orderBy('pos_products_gen_details.priority', 'desc')
            ->get();

        $variationProductCount = Addon::whereIn(
            'addon_category_id',
            InventoryVariation::whereIn(
                'product_id',
                DB::table('pos_products_gen_details')
                    ->where('branch_id', session('branch'))
                    ->where('product_id', $request->id)
                    ->pluck('pos_item_id')
            )
                ->where('status', 1)
                ->pluck('variation_id')
        )
            ->groupBy('addon_category_id')
            ->select(DB::raw('count(id) as countProduct,addon_category_id'))
            ->get();

        return view('Inventory.variable-products', [
            'generalItem'            => $check_exists,
            'uom'                    => $inventory->uom(),
            'posProduct_details'     => $posProducts->getposproducts_filter_by_productId($request->id),
            'department'             => $inventory->department(),
            'totalvariation'         => $totalvariation,
            'inventoryVariations'    => $inventoryVariations,
            'variationProductCount'  => $variationProductCount,
            'addonCategories'        => AddonCategory::with("addons")->whereIn("id", DB::table('inventory_addons')->where(['product_id' => $request->id, 'status' => 1, "inventory_addon_type" => 'general-inventory'])->pluck('addon_id'))->where(["company_id" => session("company_id"), "mode" => 'addons'])->orderBy('priority', 'desc')->get(),
            'attributes' => Attribute::get_attributes(),
            //   'references' => $references,
        ]);
    }

    public function get_variableProduct(Request $request)
    {
        $getVariation = DB::table('addon_categories')
                            ->where('id', $request->variationId)
                            ->where('company_id', session('company_id'))
                            ->first();

        if($getVariation != null) {
            // Get variations with the same name
            $getSameNameVariationId = DB::table('addon_categories')
                                        ->where('name', $getVariation->name)
                                        ->where('status', 1)
                                        ->where('company_id', session('company_id'))
                                        ->pluck('id');

                if ($getSameNameVariationId->isNotEmpty()) {
                // Get product IDs for variations with the same name
                   $existingProductIds = DB::table('inventory_variations')
                                            ->whereIn('product_id', DB::table('pos_products_gen_details')
                                                                ->where('product_id', $request->id)
                                                                ->where('branch_id', session('branch'))
                                                                ->where('status_id', 1)
                                                                ->pluck('pos_item_id'))
                                            ->whereIn('variation_id', $getSameNameVariationId)
                                            ->pluck('product_id');
                }
        }

            // Query for POS products
            $posProductsQuery = DB::table('pos_products_gen_details')
                        ->where('branch_id', session('branch'))
                        ->where('product_id', $request->id)
                        ->where('status_id', 1)
                        ->get();

            // Filter out existing product IDs if any
            if (isset($existingProductIds) && $existingProductIds->isNotEmpty()) {
                 $posProductsQuery = $posProductsQuery->whereNotIn('pos_item_id', $existingProductIds);
            }

            // Return the final query result
            return $posProductsQuery;


    //    $get = DB::table('inventory_variations')
    //                 ->whereIn('product_id',DB::table('pos_products_gen_details')
    //                                             ->where('product_id',$request->id)
    //                                             ->where('branch_id', session('branch'))
    //                                             ->where('status_id',1)
    //                                             ->pluck('pos_item_id')
    //                             )
    //                 ->where('variation_id',$request->variationId)
    //                 ->pluck('product_id');  // get pos product id already exists this variation ($request->variationId)

    //    $posProductsQuery = DB::table('pos_products_gen_details')
    //                         ->where('branch_id', session('branch'))
    //                         ->where('product_id', $request->id)
    //                         ->where('status_id', 1)
    //                         ->get();



    }

    public function get_generalItem(Request $request)
    {
        return DB::table('inventory_general')
            ->where('company_id', session('company_id'))
            ->where('department_id', $request->depart)
            ->where('sub_department_id', $request->subDepart)
            ->where('status', 1)
            ->get();
    }

    public function get_generalItem_withoutAddonBind(Request $request)
    {
        return DB::table('inventory_general')
                    ->whereNotIn('id',DB::table('inventory_addons')
                        ->whereIn('addon_id',DB::table('addon_categories')
                                            ->where('name',$request->addonName)
                                            ->pluck('id')
                                )
                                ->where('status',1)
                                ->where('inventory_addon_type','general-inventory')
                                ->pluck('product_id')
                    )
                    ->where('company_id', session('company_id'))
                    ->where('department_id', $request->depart)
                    ->where('sub_department_id', $request->subDepart)
                    ->where('status', 1)
                    ->get();

        // return DB::table('inventory_general')
        //         ->where('company_id', session('company_id'))
        //         ->where('department_id', $request->depart)
        //         ->where('sub_department_id', $request->subDepart)
        //         ->where('status', 1)
        //         ->get();
    }

    public function copyGeneralProduct_bind_addon(Request $request){
       try{

          if(empty($request->products) || empty($request->addonId)){
            return response()->json('Product not selected!', 500);
          }
        DB::beginTransaction();
        foreach ($request->products as $prodId) {
            $getAddon = AddonCategory::where('id', $request->addonId)->where('company_id',session("company_id"))->first();

                if ($getAddon == null) {
                    return response()->json('Addon not found!', 500);
                }

                $getAddonCategoryId = AddonCategory::create([
                    "name"               => $getAddon->name,
                    "show_website_name"  => $getAddon->name,
                    "user_id"            => auth()->user()->id,
                    "company_id"         => session("company_id"),
                    "type"               => $getAddon->type,
                    "is_required"        => $getAddon->is_required,
                    "mode"               => 'addons',
                    "addon_limit"        => $getAddon->addon_limit,
                ]);

                if ($getAddonCategoryId) {
                    $getAddonProducts = Addon::where('addon_category_id', $getAddon->id)->get();

                    foreach ($getAddonProducts as $addonProd) {
                        Addon::create([
                            "inventory_product_id"   => $addonProd->inventory_product_id,
                            "name"                   => $addonProd->name,
                            "price"                  => $addonProd->price,
                            "addon_category_id"      => $getAddonCategoryId->id,
                            "user_id"                => auth()->user()->id,
                        ]);
                    }

                    InventoryAddon::create([
                        'product_id'           => $prodId,
                        'addon_id'             => $getAddonCategoryId->id,
                        'inventory_addon_type' => 'general-inventory',
                        'status'               => 1,
                        'created_at'           => date("Y-m-d H:i:s"),
                        'updated_at'           => date("Y-m-d H:i:s"),
                    ]);
                }
            }
            DB::commit();
            return response()->json("This addon set to selected product",200);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json($e->getMessage(),500);
        }

    }

    public function autoGenerateCode_variableProduct(Request $request)
    {
        $code = rand(1000000, 9999999);

        $resp = DB::table('pos_products_gen_details')->where(['item_code' => $code, 'product_id' => $request->product_id])->count();
        if ($resp > 0) {
            $code = rand(1000000, 9999999);
            return $code;
        } else {
            return $code;
        }
    }

    public function storeVariableProduct(Request $request, posProducts $posProducts)
    {
        $imageName = null;

        $rules = [
            'item_code'  => 'required',
            'item_name'  => 'required|regex:/^[a-zA-Z0-9\s\x{0600}-\x{06FF}\x{0750}-\x{077F}\-\(\)\.]+$/u',
            'attribute'  => 'required',
            'uom'        => 'required',
            'item_price' => 'required',
        ];

        $this->validate($request, $rules);

        $exsist = $posProducts->exsist_chk($request->itemName, $request->finishgood);
        if ($exsist[0]->counts > 0) {

            return redirect()->route('createVariableProduct', $request->finishgood)->withErrors('variable_product_name_error', 'This ' . $request->item_name . ' variable product name is already taken. Try again')->withInputs();
        }

        if (!empty($request->productImage)) {
            $request->validate([
                'image' => 'image|mimes:jpeg,png,jpg,webp|max:5120',
            ]);
            $getImageName = $this->uploads($request->productImage, "images/products/");
            $imageName = !empty($getImageName) ? $getImageName['fileName'] : null;
            // $pname = str_replace(' ', '', $request->item_name);
            // $imageName = $pname . '.' . $request->productImage->getClientOriginalExtension();
            // $request->productImage->move(public_path('assets/images/products/'), $imageName);
        }
        $items = [
            'item_code'           => $request->item_code,
            'priority'            => empty($request->item_priority) ?? 0,
            'attribute'           => $request->attribute,
            'description'         => $request->item_description,
            'item_name'           => $request->item_name,
            'product_id'          => $request->finishgood,
            'uom'                 => $request->uom,
            'branch_id'           => session("branch"),
            'image'               => $imageName,
            'quantity'            => 1,
            'status_id'           => 1,
            'is_hidden_attribute' => isset($request->attribute_mode) ? 1 : 0,
        ];

        $itemid = $posProducts->insert('pos_products_gen_details', $items);

        if ($itemid) {

            if(isset($request->attribute_mode)){
                $posProducts->update_pos_gendetails_finishgoodId($request->finishgood,['is_hidden_attribute' => isset($request->attribute_mode) ? 1 : 0]);
            }

            $items = [
                'online_price' => $request->item_price,
                'retail_price' => $request->item_price,
                'pos_item_id' => $itemid,
                'status_id' => 1,
                'date' => date('Y-m-d'),
            ];
            $price = $posProducts->insert('pos_product_price', $items);

            Session::flash('success', 'Success');
        } else {
            Session::flash('error', 'Error! Server Issue! Record is not submit.');
        }

        return redirect()->route('createVariableProduct', $request->finishgood);
    }

    public function VariableProduct_set_to_generalProduct(Request $request, posProducts $posProducts)
    {
        try {

            $item_code = $request->item_code;
            $imageName = null;

            foreach ($item_code as $val) {
                DB::beginTransaction();
                $exsist = $posProducts->exsist_chk($request->variableName, $val);
                if ($exsist[0]->counts == 0) {
                    $posItemId = $request->variableId;
                    $genItemId = $request->generalInventoryCode;
                    $getPosProduct =  DB::table('pos_products_gen_details')
                        ->where('branch_id', session('branch'))
                        ->where('product_id', $genItemId)
                        ->where('pos_item_id', $posItemId)
                        ->where('status_id', 1)
                        ->first();

                    if ($getPosProduct == null) {
                        return response()->json(["status" => 500, "msg" => 'server issue! product not found.']);
                    }
                    if (!empty($getPosProduct->image)) {
                        $pname     = strtolower(str_replace(' ', '', $getPosProduct->item_name));
                        $imageName = $pname . '-' . $val . '.' . pathinfo($getPosProduct->image, PATHINFO_EXTENSION);

                        if (Storage::disk('public')->exists('images/products/'.$getPosProduct->image)) {
                            Storage::disk('public')->copy('images/products/' . $getPosProduct->image, 'images/products/' . $imageName);
                        }
                    }

                    $request['product_id'] = $getPosProduct->product_id;

                    $items = [
                        'item_code'   => $this->autoGenerateCode_variableProduct($request),
                        'priority'    => $getPosProduct->priority,
                        'attribute'   => $getPosProduct->attribute,
                        'item_name'   => $getPosProduct->item_name,
                        'product_id'  => $val,
                        'uom'         => $getPosProduct->uom,
                        'branch_id'   => session("branch"),
                        'image'       => $imageName,
                        'quantity'    => 1,
                        'status_id'   => 1,
                    ];

                    $itemid = $posProducts->insert('pos_products_gen_details', $items);

                    if ($itemid) {
                        $getPosProduct =  DB::table('pos_product_price')
                            ->where('pos_item_id', $posItemId)
                            ->where('status_id', 1)
                            ->first();

                        $items = [
                            'online_price' => $getPosProduct->online_price,
                            'retail_price' => $getPosProduct->retail_price,
                            'pos_item_id'  => $itemid,
                            'status_id' => 1,
                            'date' => date('Y-m-d'),
                        ];
                        $price = $posProducts->insert('pos_product_price', $items);
                    }
                }
            }

            DB::commit();
            return response()->json(["status" => 200]);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(["status" => 500, "msg" => $e->getMessage()]);
        }
    }

    public function updateVariableProduct(Request $request, posProducts $posProducts)
    {
        try {
            $imageName = null;

            $exsist = DB::select('SELECT COUNT(pos_item_id) AS counts FROM pos_products_gen_details WHERE status_id=1 and branch_id = ' . session('branch') . ' and pos_item_id != ? and product_id = ? and item_name = ?', [$request->item_id, $request->finishgood, $request->item_name]);

            if ($exsist[0]->counts > 0) {
                return response()->json(['status' => 409, 'msg' => 'This ' . $request->item_name . ' variable product name is already taken. Try again', 'control' => 'item_name']);
            }

            $exist_itemCode = $posProducts->exsist_chk_itemcode_notEqualItemId($request->item_code, $request->item_id);
            if ($exist_itemCode[0]->counts > 0) {
                return response()->json(['status' => 409, 'msg' => 'This ' . $request->item_code . ' variable product code is already taken. Try again', 'control' => 'item_code']);
            }


            if (!empty($request->item_image)) {

                // 			$request->validate([
                // 			  'image' => 'image|mimes:jpeg,png,jpg|max:2048',
                // 			]);

                $validator = Validator::make($request->all(), [
                    'item_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120'
                ]);

                if ($validator->fails()) {
                    return response()->json(['status' => 500, 'msg' => 'product image accept only this file format {jpg,png,jpeg,webp} ', 'control' => 'item_image_vpmd']);
                }

                // uploads() (MediaTrait) purani image (prevImageName) khud mita deta hai
                $getImage = $this->uploads($request->item_image, 'images/products/', $request->prevImageName);
                $imageName = !empty($getImage) ? $getImage['fileName'] : null;
                // $pname = str_replace(' ', '', $request->item_name);
                // $imageName = time() . '.' . $request->item_image->getClientOriginalExtension();
                // $request->item_image->move(public_path('assets/images/products/'), $imageName);
            }

            $items = [
                'item_code'   => $request->item_code,
                'item_name'   => $request->item_name,
                'quantity'    => 1,
                'uom'         => $request->uom,
                'priority'    => $request->priority,
                'attribute'   => $request->attribute,
                'description' => $request->item_description,
                'is_hidden_attribute' => isset($request->attribute_mode) ? 1 : 0,
            ];

            if ($imageName != null) {
                $items['image'] =  $imageName;
            }

            $update = $posProducts->update_pos_gendetails($request->item_id, $items);

            if(isset($request->attribute_mode)){
                $posProducts->update_pos_gendetails_finishgoodId($request->finishgood,['is_hidden_attribute' => isset($request->attribute_mode) ? 1 : 0]);
            }

            //get id and change status to inactive
            $id = $posProducts->getid($request->item_id);
            $items = [
                'status_id' => 2, //inactive old price
                'date' => date('Y-m-d'),
            ];
            $result = $posProducts->update_pos_price($id[0]->price_id, $items);

            //insert new price in price table and status 1
            $items = [
                'retail_price' => $request->price,
                'online_price' => $request->price,
                'pos_item_id' => $request->item_id,
                'status_id' => 1,
                'date' => date('Y-m-d'),
            ];
            $result = $posProducts->insert('pos_product_price', $items);

            return response()->json(['status' => 200]);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'msg' => $e->getMessage()]);
        }
    }


    public function deleteVariableProduct(posProducts $posProducts, Request $request)
    {
        $items = [
            'status_id' => 2,
        ];

        if ($posProducts->update_pos_gendetails($request->id, $items)) {
            return 1;
        } else {
            return 0;
        }

        //return redirect()->route('createVariableProduct',$request->finishgood);
    }

    public function reloadVariation_singleProduct(Request $request)
    {
        $variationHead = InventoryVariation::where('inventory_variations.product_id', $request->id)
            ->where('inventory_variations.status', 1)
            ->join('addon_categories', 'addon_categories.id', 'inventory_variations.variation_id')
            ->join('pos_products_gen_details', 'pos_products_gen_details.pos_item_id', 'inventory_variations.product_id')
            ->select('inventory_variations.*', 'addon_categories.name', 'addon_categories.type', 'addon_categories.priority', 'addon_categories.is_required', 'addon_categories.addon_limit', 'pos_products_gen_details.item_name')
            ->get();

        $variationProductCount = Addon::whereIn(
            'addon_category_id',
            InventoryVariation::where('product_id', $request->id)
                ->where('status', 1)
                ->pluck('variation_id')
        )
            ->groupBy('addon_category_id')
            ->select(DB::raw('count(id) as countProduct,addon_category_id'))
            ->get();

        return response()->json(['variationHead' => $variationHead, 'variationProductCount' => $variationProductCount]);
    }

    public function getInventoryVariationProduct_values(Request $request)
    {

        $getVariation = DB::table('addon_categories')
                            ->where('id', $request->id)
                            ->where('company_id', session('company_id'))
                            ->first();

        if($getVariation != null) {
            // Get variations with the same name
            $getSameNameVariationId = DB::table('addon_categories')
                                        ->where('name', $getVariation->name)
                                        ->where('status', 1)
                                        ->where('company_id', session('company_id'))
                                        ->pluck('id');

                if ($getSameNameVariationId->isNotEmpty()) {
                // Get product IDs for variations with the same name
                   $existingProductIds = DB::table('inventory_variations')
                                            ->whereIn('product_id', DB::table('pos_products_gen_details')
                                                                ->where('product_id', $request->fnshGoodProd)
                                                                ->where('branch_id', session('branch'))
                                                                ->where('status_id', 1)
                                                                ->pluck('pos_item_id'))
                                            ->whereIn('variation_id', $getSameNameVariationId)
                                            ->pluck('product_id');
                }
        }

            // Query for POS products
            $posProductsQuery = DB::table('pos_products_gen_details')
                                    ->where('branch_id', session('branch'))
                                    ->where('product_id', $request->fnshGoodProd)
                                    ->where('status_id', 1)
                                    ->get();

            // Filter out existing product IDs if any
            if (isset($existingProductIds) && $existingProductIds->isNotEmpty()) {
                 $posProductsQuery = $posProductsQuery->whereNotIn('pos_item_id', $existingProductIds);
            }

        $variationPriority =  DB::table('inventory_variations')
                                ->join('addon_categories','addon_categories.id','inventory_variations.variation_id')
                                ->where('inventory_variations.product_id',$request->posItemId)
                                ->where('inventory_variations.variation_id','!=',$request->id)
                                ->where('inventory_variations.status',1)
                                ->select('inventory_variations.priority','addon_categories.name')
                                ->get();


        $data = Addon::select('addons.id', 'addons.name', 'addons.inventory_product_id', 'addons.price', 'inventory_department.department_name', 'inventory_general.department_id', 'inventory_sub_department.sub_depart_name')
                    ->join('inventory_general', 'inventory_general.id', 'addons.inventory_product_id')
                    ->join('inventory_department', 'inventory_department.department_id', 'inventory_general.department_id')
                    ->join('inventory_sub_department', 'inventory_sub_department.sub_department_id', 'inventory_general.sub_department_id')
                    ->where('addons.addon_category_id', $request->id)
                    ->where('addons.status', 1)
                    ->get();

        return  response()->json(['variationValues'=>$data,'posProdCount'=>$posProductsQuery->count(),'variationPriority'=>$variationPriority]);

        // return InventoryVariationProduct::where('inventory_variation_products.inventory_variation_id',$request->id)
        //                                    ->where('inventory_variation_products.status',1)
        //                                    ->join('addons','addons.id','inventory_variation_products.product_id')
        //                                    ->join('inventory_general','inventory_general.id','addons.inventory_product_id')
        //                                    ->join('inventory_department','inventory_department.department_id','inventory_general.department_id')
        //                                    ->join('inventory_sub_department','inventory_sub_department.sub_department_id','inventory_general.sub_department_id')
        //                                    ->select('inventory_variation_products.*','addons.name','addons.inventory_product_id','addons.price','inventory_department.department_name','inventory_general.department_id','inventory_sub_department.sub_depart_name')
        //                                    ->get();

    }

    public function get_variationPriority(Request $request){
        $query = DB::table('inventory_variations')
                    ->join('addon_categories', 'addon_categories.id', '=', 'inventory_variations.variation_id')
                    ->where('inventory_variations.product_id', $request->posItemId)
                    ->where('inventory_variations.status', 1)
                    ->select('inventory_variations.priority', 'addon_categories.name');

        // Agar $request->id hai to condition apply karein
        if ($request->variationId) {
           $query->where('inventory_variations.variation_id', '!=', $request->variationId);
        }

        return response()->json($query->get());
    }

    public function set_variationAllVariableProduct(Request $request)
    {
        try {
            $posItemId = $request->itemId;

            if ($posItemId == null && !isset($request->itemId)) {
                return response()->json('Item not selected!', 500);
            }

            foreach ($posItemId as $val_positem) {
                DB::beginTransaction();
                $count = AddonCategory::whereIn("id", DB::table('inventory_variations')->where('product_id', $val_positem)->where('status', 1)->pluck('variation_id'))->where("status", 1)->where("name", AddonCategory::where('id', $request->variationId)->pluck('name'))->count();

                if ($count == 0) {
                    $getVariation = AddonCategory::where('id', $request->variationId)->first();

                    if ($getVariation == null) {
                        return response()->json('variation not found!', 500);
                    }

                    $getAddonCategoryId = AddonCategory::create([
                        "name"               => $getVariation->name,
                        "show_website_name"  => $getVariation->name,
                        "user_id"            => auth()->user()->id,
                        "company_id"         => session("company_id"),
                        "type"               => $getVariation->type,
                        "is_required"        => 1,
                        "mode"                 => 'variations',
                        "addon_limit"        => $getVariation->addon_limit,
                    ]);

                    if ($getAddonCategoryId) {
                        $getproducts = Addon::where('addon_category_id', $request->variationId)->where('status', 1)->get();

                        foreach ($getproducts as $val_prod) {
                            Addon::create([
                                "inventory_product_id"   => $val_prod->inventory_product_id,
                                "name"                   => $val_prod->name,
                                "price"                  => $val_prod->price,
                                "addon_category_id"      => $getAddonCategoryId->id,
                                "user_id"                => auth()->user()->id,
                            ]);
                        }

                        $getInventoryVariation_ID = InventoryVariation::create([
                            'product_id'    => $val_positem,
                            'variation_id'  => $getAddonCategoryId->id,
                            'status'        => 1,
                            'created_at'    => date("Y-m-d H:i:s"),
                            'updated_at'    => date("Y-m-d H:i:s"),
                        ]);
                    }
                }
            }
            DB::commit();
            return response()->json(["status" => 200]);
        } catch (\Exception $e) {
            DB::rollback();
            return response()->json(["status" => 500, "msg" => $e->getMessage()]);
        }
    }

    // variable product sub variation
    public function addVariation(Request $request)
    {
        // return $request;
        try {
            $count = AddonCategory::whereIn("id", DB::table('inventory_variations')->where('product_id', $request->item_id)->where('status', 1)->pluck('variation_id'))->where("status", 1)->where("name", $request->variation_name)->count();

            if ($count != 0) {
                return response()->json(["status" => 409, "control" => "variation_name", "msg" => "This " . $request->variation_name . " group name is already taken from product " . $request->item_name]);
            }

            // if(!empty($request->priority_variation_md)){
            //     $priority = (int) $request->priority_variation_md;
            //     $priority++;
            // }

            // 			if($count == 0){
            $getAddonCategoryId = AddonCategory::create([
                "name"               => $request->variation_name,
                "show_website_name"  => $request->variation_name,
                "user_id"            => auth()->user()->id,
                "company_id"         => session("company_id"),
                "type"               => $request->variation_type,
                "is_required"        => 1,
                "priority"           => $request->priority_variation_md,
                "mode"               => 'variations',
                "addon_limit"        => isset($request->selection_limited) ? $request->selection_limited : 0,
            ]);

            if ($getAddonCategoryId) {
                $getproducts = $request->products;
                $getPrice    = $request->price;
                for ($i = 0; $i < count($getproducts); $i++) {
                    $getInventoryName = DB::table('inventory_general')->where('id', $getproducts[$i])->first();
                    Addon::create([
                        "inventory_product_id"   => $getproducts[$i],
                        "name"                   => $getInventoryName->product_name,
                        "price"                  => $getPrice[$i],
                        "addon_category_id"      => $getAddonCategoryId->id,
                        "user_id"                => auth()->user()->id,
                    ]);
                }

                $getInventoryVariation_ID = InventoryVariation::create([
                    'product_id'    => $request->item_id,
                    'variation_id'  => $getAddonCategoryId->id,
                    'status'        => 1,
                    'created_at'    => date("Y-m-d H:i:s"),
                    'updated_at'    => date("Y-m-d H:i:s"),
                ]);

                // if($getInventoryVariation_ID){
                //       $getVariationGroup_values = Addon::where('addon_category_id',$getAddonCategoryId->id)->get();
                //         foreach($getVariationGroup_values  as $prod_val){
                //                  InventoryVariationProduct::create([
                //                                                     'inventory_variation_id'  => $getInventoryVariation_ID->id,
                //                                                     'product_id'              => $prod_val->id,
                //                                                     'status'                  => 1,
                //                                               ]);
                //         }
                // }
            }
            return response()->json(["status" => 200]);
        } catch (\Exception $e) {
            return response()->json(["status" => 500, "msg" => $e->getMessage()]);
        }
    }

    public function updateVariation(Request $request)
    {
        try {
            $count = AddonCategory::whereIn("id", DB::table('inventory_variations')->where('product_id', $request->item_id)->where('variation_id', '!=', $request->variation_id)->where('status', 1)->pluck('variation_id'))->where("status", 1)->where("name", $request->variation_name)->count();

            if ($count != 0) {
                return response()->json(["status" => 409, "control" => "variation_name", "msg" => "This " . $request->variation_name . " group name is already taken from product " . $request->item_name]);
            }

            AddonCategory::where('id', $request->variation_id)->update(['status' => 0]);
            Addon::where('addon_category_id', $request->variation_id)->update(['status' => 0]);

            $getId_InventoryVariation = InventoryVariation::where('product_id', $request->item_id)->where('variation_id', $request->variation_id)->pluck('id');
            InventoryVariation::where('product_id', $request->item_id)->where('variation_id', $request->variation_id)->update(['status' => 0]);
            //InventoryVariationProduct::where('inventory_variation_id', $getId_InventoryVariation)->update(['status' => 0]);

            // if(!empty($request->priority_variation_md)){
            //     $priority = (int) $request->priority_variation_md;
            //     $priority++;
            // }

            $getAddonCategoryId = AddonCategory::create([
                "name"               => $request->variation_name,
                "show_website_name"  => $request->variation_name,
                "user_id"            => auth()->user()->id,
                "company_id"         => session("company_id"),
                "type"               => $request->variation_type,
                "priority"           => $request->priority_variation_md,
                "is_required"        => 1,
                "mode"               => 'variations',
                "addon_limit"        => isset($request->selection_limited) ? $request->selection_limited : 0,
            ]);

            if ($getAddonCategoryId) {
                $getproducts = $request->products;
                $getPrice    = $request->price;
                for ($i = 0; $i < count($getproducts); $i++) {
                    $getInventoryName = DB::table('inventory_general')->where('id', $getproducts[$i])->first();
                    Addon::create([
                        "inventory_product_id"   => $getproducts[$i],
                        "name"                   => $getInventoryName->product_name,
                        "price"                  => $getPrice[$i],
                        "addon_category_id"      => $getAddonCategoryId->id,
                        "user_id"                => auth()->user()->id,
                    ]);
                }

                $getInventoryVariation_ID = InventoryVariation::create([
                    'product_id'    => $request->item_id,
                    'variation_id'  => $getAddonCategoryId->id,
                    'status'        => 1,
                    'created_at'    => date("Y-m-d H:i:s"),
                    'updated_at'    => date("Y-m-d H:i:s"),
                ]);

                // if($getInventoryVariation_ID){
                //       $getVariationGroup_values = Addon::where('addon_category_id',$getAddonCategoryId->id)->get();
                //         foreach($getVariationGroup_values  as $prod_val){
                //                  InventoryVariationProduct::create([
                //                                                     'inventory_variation_id'  => $getInventoryVariation_ID->id,
                //                                                     'product_id'              => $prod_val->id,
                //                                                     'status'                  => 1,
                //                                               ]);
                //         }

                // }


            }
            return response()->json(["status" => 200]);
        } catch (\Exception $e) {
            return response()->json(["status" => 500, "msg" => $e->getMessage()]);
        }
    }

    public function removeVariation(Request $request)
    {
        if (AddonCategory::where('id', $request->variation_group_id)->update(['status' => 0])) {
            $getID =  InventoryVariation::where('variation_id', $request->variation_group_id)->where('product_id', $request->item_id)->pluck('id');
            InventoryVariation::where('variation_id', $request->variation_group_id)->where('product_id', $request->item_id)->update(['status' => 0]);
            InventoryVariationProduct::where('inventory_variation_id', $getID)->update(['status' => 0]);
            return response()->json(["status" => 200]);
        } else {
            return response()->json(["status" => 500, "msg" => 'Server issue! record is not removed.']);
        }
    }


    // Start Deal Products
    public function createDealProduct(Request $request, inventory $inventory, posProducts $posProducts)
    {
        $where = ['id' => $request->id, 'status' => 1];
        $check_exists =  $inventory->check_exists($where); //DB::table('inventory_general')->where('id',$request->id)->count();

        if ($check_exists == null) {
            Session::flash('error', 'Product not found');
            return redirect()->route('invent-list');
        }

        return view('Inventory.deal-products', [
            'department'        => $inventory->department(),
            'generalItem'       => $check_exists,
            'dealHead'          => DB::table('inventory_deal_general')
                                        ->where('inventory_deal_id', $request->id)
                                        ->where('status', 1)
                                        // ->join('addon_categories','addon_categories.id','inventory_deal_general.group_id')
                                        // ->select('inventory_deal_general.*','addon_categories.name','addon_categories.type as group_type','addon_categories.addon_limit as selection_limit')
                                        ->orderBy('priority', 'DESC')
                                        ->get(),

            'dealChild'        => DB::table('inventory_deal_details')->whereIn(
                'inventory_general_id',
                DB::table('inventory_deal_general')
                    ->where('inventory_deal_id', $request->id)
                    ->pluck('id')
            )
                // ->join('addons','addons.id','inventory_deal_details.sub_group_id')
                // ->join('inventory_general','inventory_general.id','addons.inventory_product_id')
                ->where('inventory_deal_details.status', 1)
                // ->select('inventory_deal_details.*','addons.inventory_product_id','addons.name','addons.quantity','inventory_general.department_id')
                ->select('inventory_deal_details.*')
                ->get(),

            'dealprodAddons'   => DB::table('inventory_addons')
                ->whereIn(
                    'product_id',
                    DB::table('inventory_deal_details')
                        ->whereIn(
                            'inventory_general_id',
                            DB::table('inventory_deal_general')
                                ->where('inventory_deal_id', $request->id)
                                ->pluck('id')
                        )
                        //   ->join('addons','addons.id','inventory_deal_details.sub_group_id')
                        ->where('inventory_deal_details.status', 1)
                        //   ->pluck('addons.inventory_product_id')
                        ->pluck('inventory_deal_details.id')
                )
                ->where('inventory_addon_type', 'deal')
                ->where('status', 1)
                ->groupBy('product_id')
                ->select(DB::raw('product_id, count(addon_id) as counts'))
                ->get(),
        ]);
    }

    public function reload_dealProducts(Request $request)
    {
        return response()->json([
            'dealChild'        => DB::table('inventory_deal_details')
                ->where('inventory_general_id', $request->id)
                ->where('status', 1)
                ->get(),

            'dealprodAddons'   => DB::table('inventory_addons')
                ->whereIn(
                    'product_id',
                    DB::table('inventory_deal_details')
                        ->where('inventory_general_id', $request->id)
                        ->where('status', 1)
                        ->pluck('id')
                )
                ->where('inventory_addon_type', 'deal')
                ->where('status', 1)
                ->groupBy('product_id')
                ->select(DB::raw('product_id, count(addon_id) as counts'))
                ->get(),

            // 'dealChild'        => DB::table('inventory_deal_details')
            //                         ->join('addons','addons.id','inventory_deal_details.sub_group_id')
            //                         ->join('inventory_general','inventory_general.id','addons.inventory_product_id')
            //                         ->where('inventory_general_id',$request->id)
            //                         ->where('inventory_deal_details.status',1)
            //                         ->select('inventory_deal_details.*','addons.inventory_product_id','addons.name','addons.quantity','inventory_general.department_id')
            //                         ->get(),

            // 'dealprodAddons'   => DB::table('inventory_addons')
            //                          ->whereIn('product_id',DB::table('inventory_deal_details')
            //                                                   ->where('inventory_general_id',$request->id)
            //                                                   ->join('addons','addons.id','inventory_deal_details.sub_group_id')
            //                                                   ->where('inventory_deal_details.status',1)
            //                                                   ->pluck('addons.inventory_product_id')
            //                                   )
            //                          ->where('inventory_addon_type','deal')
            //                          ->where('status',1)
            //                          ->groupBy('product_id')
            //                          ->select(DB::raw('product_id, count(addon_id) as counts'))
            //                          ->get(),
        ]);
    }

    public function storeDeal_product(Request $request)
    {
        try {

            $count = DB::table('inventory_deal_general')->where('inventory_deal_id', $request->finishgood)->where('status', 1)->where("name", $request->group_name)->count();

            if ($count != 0) {
                return response()->json(["status" => 409, "control" => "group_name", "msg" => "This " . $request->group_name . " group name is already taken from product " . $request->itemName]);
            }

            $priorityCheck = DB::table('inventory_deal_general')->where('inventory_deal_id', $request->finishgood)->where('status', 1)->where("priority", $request->priority)->count();

            if ($priorityCheck != 0 && $count == 0) {
                return response()->json(['status' => 409, 'control' => 'priority', 'msg' => 'This priority number is already taken!']);
            }

            $getInventoryDealGeneral_ID = InventoryDealGeneral::create([
                'inventory_deal_id' => $request->finishgood,
                'group_id'          => 1,
                'name'              => $request->group_name,
                'type'              => $request->group_type,
                'selection_limit'   => ($request->group_type == 'multiple' ? $request->selection_limit : 0),
                'priority'          => $request->priority,
                'status'            => 1,
                'created_at'        => date("Y-m-d H:i:s"),
                'updated_at'        => date("Y-m-d H:i:s"),
            ]);

            if ($getInventoryDealGeneral_ID) {
                $getproducts = $request->products;
                $getQunatity = $request->product_qty;
                for ($i = 0; $i < count($getproducts); $i++) {
                    $getInventoryName = DB::table('inventory_general')->where('id', $getproducts[$i])->first();
                    InventoryDealDetail::create([
                        'inventory_general_id'  => $getInventoryDealGeneral_ID->id,
                        'product_id'            => $getproducts[$i],
                        'product_name'          => $getInventoryName->product_name,
                        'product_quantity'      => $getQunatity[$i],
                    ]);
                }

                DB::table('inventory_general')
                  ->where('company_id',session('company_id'))
                  ->where('id',$request->finishgood)
                  ->update(['is_deal'=>1]);
            }
            return response()->json(["status" => 200]);
        } catch (\Exception $e) {
            return response()->json(["status" => 500, "msg" => $e->getMessage()]);
        }
    }


    public function updateDeal_product(Request $request)
    {
        try {
            $count = DB::table('inventory_deal_general')->where('inventory_deal_id', $request->finishgood)->where('id', '!=', $request->id_editmd)->where('status', 1)->where("name", $request->group_name)->count();

            if ($count != 0) {
                return response()->json(["status" => 409, "control" => "group_name_editmd", "msg" => "This " . $request->group_name . " group name is already taken from product " . $request->inventory_name]);
            }

            $priorityCheck = DB::table('inventory_deal_general')->where('inventory_deal_id', $request->finishgood)
                ->where('id', '!=', $request->id_editmd)->where('status', 1)
                ->where("priority", $request->priority)->count();

            if ($priorityCheck != 0 && $count == 0) {
                return response()->json(['status' => 409, 'control' => 'priority_editmd', 'msg' => 'This priority number is already taken!']);
            }

            $getInventoryDealGeneral_ID = InventoryDealGeneral::create([
                'inventory_deal_id' => $request->finishgood,
                'group_id'          => 1,
                'name'              => $request->group_name,
                'type'              => $request->group_type,
                'selection_limit'   => ($request->group_type == 'multiple' ? $request->selection_limit : 0),
                'priority'          => $request->priority,
                'status'            => 1,
                'created_at'        => date("Y-m-d H:i:s"),
                'updated_at'        => date("Y-m-d H:i:s"),
            ]);

            if ($getInventoryDealGeneral_ID) {
                InventoryDealGeneral::where('inventory_deal_id', $request->finishgood)->where('id', $request->id_editmd)->update(['status' => 0]);

                $getproducts = $request->products;
                $getQunatity = $request->product_qty;
                for ($i = 0; $i < count($getproducts); $i++) {
                    $getInventoryName = DB::table('inventory_general')->where('id', $getproducts[$i])->first();

                    $getId = InventoryDealDetail::create([
                        'inventory_general_id'  => $getInventoryDealGeneral_ID->id,
                        'product_id'            => $getproducts[$i],
                        'product_name'          => $getInventoryName->product_name,
                        'product_quantity'      => $getQunatity[$i],
                    ]);

                    $getDeal_Addon = InventoryAddon::whereIn('product_id', InventoryDealDetail::where(['inventory_general_id' => $request->id_editmd, 'status' => 1, 'product_id' => $getproducts[$i]])
                        ->pluck('id'))
                        ->get();

                    if ($getDeal_Addon) {
                        foreach ($getDeal_Addon as $addon) {
                            InventoryAddon::create([
                                'product_id'            => $getId->id,
                                'addon_id'              => $addon->addon_id,
                                'status'                => 1,
                                'inventory_addon_type'  => 'deal',
                                'created_at'            => date("Y-m-d H:i:s"),
                                'updated_at'            => date("Y-m-d H:i:s"),
                            ]);
                        }

                        InventoryAddon::whereIn('product_id', InventoryDealDetail::where(['inventory_general_id' => $request->id_editmd, 'status' => 1, 'product_id' => $getproducts[$i]])->pluck('id'))
                            ->update(['status' => 0]);
                        InventoryDealDetail::where(['inventory_general_id' => $request->id_editmd, 'status' => 1, 'product_id' => $getproducts[$i]])
                            ->update(['status' => 0]);
                    }
                }

                return response()->json(["status" => 200]);
            } else {
                return response()->json(["status" => 500, "msg" => "Record is not saved."]);
            }
        } catch (\Exception $e) {
            return response()->json(["status" => 500, "msg" => $e->getMessage()]);
        }
    }

    public function singleDealProduct_store(Request $request)
    {
        try {

            $resp = Addon::create([
                "inventory_product_id"   => $request->product_id,
                "name"                   => $request->product_name,
                "quantity"               => $request->quantity,
                "addon_category_id"      => $request->id,
                "user_id"                => auth()->user()->id,
            ]);

            if ($resp) {
                InventoryDealDetail::create([
                    'inventory_general_id'  => $request->dealRowIdUnq,
                    'sub_group_id'          => $resp->id,
                    'status'                => 1,
                ]);
            }


            return ($resp) ? response()->json(["status" => 200]) : response()->json(["status" => 500, "msg" => " Record is not save"]);
        } catch (\Exception $e) {
            return response()->json(["status" => 500, "msg" => $e->getMessage()]);
        }
    }

    public function removeDeal_product(Request $request)
    {
        if (InventoryDealGeneral::where('id', $request->id)->update(['status' => 0]) && InventoryDealDetail::where('inventory_general_id', $request->id)->update(['status' => 0])) {
            return response()->json(["status" => 200]);
        } else {
            return response()->json(["status" => 500, "msg" => 'Server issue! record is not removed.']);
        }
    }

    // public function removeDeal_value(Request $request){
    //   if(InventoryDealDetail::where(['inventory_general_id'=>$request->general_deal_id,''])->update(['status'=>0]) && InventoryAddon::where(['product_id'=>$request->id,'inventory_addon_type'=>'deal'])->update(['status'=>0])){
    //       return response()->json(["status" => 200]);
    //   }else{
    //       return response()->json(["status" => 500,"msg"=>'Server issue! record is not removed.']);
    //   }
    // }

    public function get_addons_dealProduct(Request $request)
    {

        return response()->json([

            'addonHead'   =>  InventoryAddon::where('inventory_addons.product_id', $request->finishgood)
                ->where('inventory_addons.status', 1)
                ->where('inventory_addons.inventory_addon_type', 'deal')
                ->join('addon_categories', 'addon_categories.id', 'inventory_addons.addon_id')
                ->select('addon_categories.*')
                ->get(),
            'addon_value' =>  InventoryAddon::where('inventory_addons.product_id', $request->finishgood)
                ->where('inventory_addons.status', 1)
                ->where('inventory_addons.inventory_addon_type', 'deal')
                ->where('addons.status', 1)
                ->join('addons', 'addons.addon_category_id', 'inventory_addons.addon_id')
                ->select('addons.id', 'addons.addon_category_id', 'addons.inventory_product_id', 'addons.name', 'addons.price')
                ->get()
        ]);
    }

    // public function get_addon_dealProduct_values(Request $request){
    //   return Addon::where('addon_category_id',$request->id)
    //               ->where('addons.status',1)
    //               ->join('inventory_general','inventory_general.id','addons.inventory_product_id')
    //               ->join('inventory_department','inventory_department.department_id','inventory_general.department_id')
    //               ->select('addons.*','inventory_department.department_name')
    //               ->get();
    // }

    public function store_addon_dealProduct(Request $request)
    {
        try {

            $count = AddonCategory::whereIn("id", DB::table('inventory_addons')->where('product_id', $request->finishgood)->where('status', 1)->where('inventory_addon_type', 'deal')->pluck('addon_id'))->where("status", 1)->where("name", $request->addon_name)->count();

            if ($count != 0) {
                return response()->json(['status' => 409, 'control' => 'addon_name', 'msg' => 'This addon name is already taken this product ' . $request->productName]);
            }

            $getAddonCategoryId = AddonCategory::create([
                "name"               => $request->addon_name,
                "show_website_name"  => $request->showebsite_name,
                "user_id"            => auth()->user()->id,
                "company_id"         => session("company_id"),
                "type"               => $request->addon_type,
                "is_required"        => isset($request->is_required) ? 1 : 0,
                "mode"                 => 'addons',
                "addon_limit"        => isset($request->selection_limit) ? $request->selection_limit : 0,
            ]);

            if ($getAddonCategoryId) {
                $getproducts = $request->products;
                $getPrice    = $request->price;
                for ($i = 0; $i < count($getproducts); $i++) {
                    $getInventoryName = DB::table('inventory_general')->where('id', $getproducts[$i])->first();
                    Addon::create([
                        "inventory_product_id"   => $getproducts[$i],
                        "name"                   => $getInventoryName->product_name,
                        'price'                  => $getPrice[$i],
                        "addon_category_id"      => $getAddonCategoryId->id,
                        "user_id"                => auth()->user()->id,
                    ]);
                }

                $getInventoryDealGeneral_ID = InventoryAddon::create([
                    'product_id'            => $request->finishgood,
                    'addon_id'              => $getAddonCategoryId->id,
                    'status'                => 1,
                    'inventory_addon_type'  => 'deal',
                    'created_at'            => date("Y-m-d H:i:s"),
                    'updated_at'            => date("Y-m-d H:i:s"),
                ]);
            }

            return response()->json(['status' => 200]);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'msg' => $e->getMessage()]);
        }
    }

    public function store_singleValue_addonDealProduct(Request $request)
    {
        try {

            $result = Addon::create([
                "inventory_product_id"   => $request->product_id,
                "name"                   => $request->product_name,
                'price'                  => $request->price,
                "addon_category_id"      => $request->id,
                "user_id"                => auth()->user()->id,
            ]);

            return ($result) ? response()->json(['status' => 200]) : response()->json(['status' => 500, 'msg' => 'Record is not saved!']);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'msg' => $e->getMessage()]);
        }
    }

    public function update_addonDealProduct(Request $request)
    {
        try {

            $count = AddonCategory::whereIn("id", DB::table('inventory_addons')->where('product_id', $request->finishgood)->where('inventory_addon_type', 'deal')->where('addon_id', '!=', $request->addonheadId)->where('status', 1)->pluck('addon_id'))->where("status", 1)->where("name", $request->addon_name)->count();

            if ($count != 0) {
                return response()->json(['status' => 409, 'control' => 'addon_name_editmdAddon', 'msg' => 'This addon name is already taken this product ' . $Request->productName]);
            }

            $getAddonCategoryId = AddonCategory::create([
                "name"               => $request->addon_name,
                "show_website_name"  => $request->showebsite_name,
                "user_id"            => auth()->user()->id,
                "company_id"         => session("company_id"),
                "type"               => $request->addon_type,
                "is_required"        => isset($request->is_required) ? 1 : 0,
                "mode"                 => 'addons',
                "addon_limit"        => isset($request->selection_limit) ? $request->selection_limit : 0,
            ]);

            if ($getAddonCategoryId) {
                $getproducts = $request->products;
                $getPrice    = $request->price;
                for ($i = 0; $i < count($getproducts); $i++) {
                    $getInventoryName = DB::table('inventory_general')->where('id', $getproducts[$i])->first();
                    Addon::create([
                        "inventory_product_id"   => $getproducts[$i],
                        "name"                   => $getInventoryName->product_name,
                        'price'                  => $getPrice[$i],
                        "addon_category_id"      => $getAddonCategoryId->id,
                        "user_id"                => auth()->user()->id,
                    ]);
                }

                $getInventoryDealGeneral_ID = InventoryAddon::create([
                    'product_id'            => $request->finishgood,
                    'addon_id'              => $getAddonCategoryId->id,
                    'status'                => 1,
                    'inventory_addon_type'  => 'deal',
                    'created_at'            => date("Y-m-d H:i:s"),
                    'updated_at'            => date("Y-m-d H:i:s"),
                ]);

                AddonCategory::where('id', $request->addonheadId)->update(['status' => 0]);
                Addon::where('addon_category_id', $request->addonheadId)->update(['status' => 0]);
                InventoryAddon::where('product_id', $request->finishgood)->where('addon_id', $request->addonheadId)->update(['status' => 0]);
            }

            return response()->json(['status' => 200]);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'msg' => $e->getMessage()]);
        }
    }

    public function removeAddon_dealProduct(Request $request)
    {
        if (AddonCategory::where('id', $request->id)->update(['status' => 0])) {
            Addon::where('addon_category_id', $request->id)->update(['status' => 0]);
            InventoryAddon::where(['product_id' => $request->product_id, 'addon_id' => $request->id, 'inventory_addon_type' => 'deal'])->update(['status' => 0]);
            return response()->json(["status" => 200]);
        } else {
            return response()->json(["status" => 500, "msg" => 'Server issue! record is not removed.']);
        }
    }

    public function removeAddonValue_dealProduct(Request $request)
    {
        if (Addon::where('id', $request->id)->update(['status' => 0])) {
            return response()->json(["status" => 200]);
        } else {
            return response()->json(["status" => 500, "msg" => 'Server issue! record is not removed.']);
        }
    }

    public function loadAddons(Request $request)
    {
        return AddonCategory::with("addons")->whereIn("id", DB::table('inventory_addons')->where(['product_id' => $request->id, 'status' => 1, "inventory_addon_type" => 'general-inventory'])->pluck('addon_id'))->where(["company_id" => session("company_id"), "mode" => 'addons'])->orderBy('priority', 'desc')->get();
    }

    public function loadAddonValues(Request $request)
    {
        return Addon::where('addon_category_id', $request->id)
            ->where('addons.status', 1)
            ->join('inventory_general', 'inventory_general.id', 'addons.inventory_product_id')
            ->join('inventory_department', 'inventory_department.department_id', 'inventory_general.department_id')
            ->join('inventory_sub_department', 'inventory_sub_department.sub_department_id', 'inventory_general.sub_department_id')
            ->select('addons.*', 'inventory_department.department_name', 'inventory_sub_department.sub_depart_name')
            ->get();
    }

    public function storeAddon(Request $request)
    {

        try {
            $count = AddonCategory::whereIn("id", DB::table('inventory_addons')->where('product_id', $request->finishgood)->where('status', 1)->where('inventory_addon_type', 'general-inventory')->pluck('addon_id'))
                ->where("status", 1)
                ->where("name", $request->addon_name)
                ->count();

            if ($count != 0) {
                return response()->json(['status' => 409, 'control' => 'addon_name', 'msg' => 'This addon name is already taken']);
            }

            $getAddonCategoryId = AddonCategory::create([
                "name"               => $request->addon_name,
                "show_website_name"  => $request->showebsite_name,
                "user_id"            => auth()->user()->id,
                "company_id"         => session("company_id"),
                "type"               => $request->addon_type,
                "is_required"        => isset($request->is_required) ? 1 : 0,
                "mode"               => 'addons',
                "priority"           => empty($request->priority) ? 0 : $request->priority,
                "addon_limit"        => isset($request->selection_limit) ? $request->selection_limit : 0,
            ]);

            if ($getAddonCategoryId) {

                $getproducts = $request->products;
                $getPrice    = $request->price;
                for ($i = 0; $i < count($getproducts); $i++) {
                    $getInventoryName = DB::table('inventory_general')->where('id', $getproducts[$i])->first();
                    Addon::create([
                        "inventory_product_id"   => $getproducts[$i],
                        "name"                   => $getInventoryName->product_name,
                        'price'                  => $getPrice[$i],
                        "addon_category_id"      => $getAddonCategoryId->id,
                        "user_id"                => auth()->user()->id,
                    ]);
                }

                $getInventoryDealGeneral_ID = InventoryAddon::create([
                    'product_id'            => $request->finishgood,
                    'addon_id'              => $getAddonCategoryId->id,
                    'status'                => 1,
                    'inventory_addon_type'  => 'general-inventory',
                    'created_at'            => date("Y-m-d H:i:s"),
                    'updated_at'            => date("Y-m-d H:i:s"),
                ]);
            }

            return response()->json(['status' => 200]);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'msg' => $e->getMessage()]);
        }
    }

    public function removeAddon(Request $request)
    {
        if (AddonCategory::where('id', $request->id)->update(['status' => 0])) {
            Addon::where('addon_category_id', $request->id)->update(['status' => 0]);
            InventoryAddon::where(['product_id' => $request->product_id, 'addon_id' => $request->id, 'inventory_addon_type' => 'general-inventory'])->update(['status' => 0]);
            return response()->json(["status" => 200]);
        } else {
            return response()->json(["status" => 500, "msg" => 'Server issue! record is not removed.']);
        }
    }

    public function removeAddonValue(Request $request)
    {
        if (Addon::where('id', $request->id)->update(['status' => 0])) {
            return response()->json(["status" => 200]);
        } else {
            return response()->json(["status" => 500, "msg" => 'Server issue! record is not removed.']);
        }
    }

    public function updateAddon(Request $request)
    {
        try {

            $count = AddonCategory::whereIn("id", DB::table('inventory_addons')->where('product_id', $request->finishgood)->where('addon_id', '!=', $request->addonheadId)->where('inventory_addon_type', 'general-inventory')->where('status', 1)->pluck('addon_id'))->where("status", 1)->where("name", $request->addon_name)->count();

            if ($count != 0) {
                return response()->json(['status' => 409, 'control' => 'addon_name_editmdAddon', 'msg' => 'This addon name is already taken this product ' . $request->productName]);
            }

            $getAddonCategoryId = AddonCategory::create([
                "name"               => $request->addon_name,
                "show_website_name"  => $request->showebsite_name,
                "user_id"            => auth()->user()->id,
                "company_id"         => session("company_id"),
                "type"               => $request->addon_type,
                "is_required"        => isset($request->is_required) ? 1 : 0,
                "mode"                 => 'addons',
                "priority"           => $request->priority,
                "addon_limit"        => isset($request->selection_limit) ? $request->selection_limit : 0,
            ]);

            if ($getAddonCategoryId) {
                $getproducts = $request->products;
                $getPrice    = $request->price;
                for ($i = 0; $i < count($getproducts); $i++) {
                    $getInventoryName = DB::table('inventory_general')->where('id', $getproducts[$i])->first();
                    Addon::create([
                        "inventory_product_id"   => $getproducts[$i],
                        "name"                   => $getInventoryName->product_name,
                        'price'                  => $getPrice[$i],
                        "addon_category_id"      => $getAddonCategoryId->id,
                        "user_id"                => auth()->user()->id,
                    ]);
                }

                $getInventoryDealGeneral_ID = InventoryAddon::create([
                    'product_id'            => $request->finishgood,
                    'addon_id'              => $getAddonCategoryId->id,
                    'status'                => 1,
                    'inventory_addon_type'  => 'general-inventory',
                    'created_at'            => date("Y-m-d H:i:s"),
                    'updated_at'            => date("Y-m-d H:i:s"),
                ]);

                AddonCategory::where('id', $request->addonheadId)->update(['status' => 0]);
                Addon::where('addon_category_id', $request->addonheadId)->update(['status' => 0]);
                InventoryAddon::where('product_id', $request->finishgood)->where('addon_id', $request->addonheadId)->update(['status' => 0]);
            }

            return response()->json(['status' => 200]);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'msg' => $e->getMessage()]);
        }
    }

    public function store_singleValueAddon(Request $request)
    {
        try {

            $result = Addon::create([
                "inventory_product_id"   => $request->product_id,
                "name"                   => $request->product_name,
                'price'                  => $request->price == '' ? 0 : $request->price,
                "addon_category_id"      => $request->id,
                "user_id"                => auth()->user()->id,
            ]);

            return ($result) ? response()->json(['status' => 200]) : response()->json(['status' => 500, 'msg' => 'Record is not saved!']);
        } catch (\Exception $e) {
            return response()->json(['status' => 500, 'msg' => $e->getMessage()]);
        }
    }


    public function imageOptimize(Request $request)
    {
    //    if (!empty($request->image)) {
    //         // Define the path to the image
    //         $pathToImage = Storage::disk('public')->path('/images/products/' . $request->image);

    //         if(!in_array(strtolower(pathinfo($request->image,PATHINFO_EXTENSION)),['jpg','jpeg'])){
    //             if (Storage::disk('public')->exists('/images/products/' .$request->image)) {
    //                 // Set headers for the image response
    //                     $headers = array(
    //                         'Content-Type'        => 'image/'.strtolower(pathinfo($request->image,PATHINFO_EXTENSION)),
    //                         'Content-Description' => $request->image,
    //                         'Cache-Control'      => 'public, max-age=604800',
    //                     );

    //                     return response()->file($pathToImage,$headers);
    //             }else{
    //                 return  $this->notFoundImage();
    //             }
    //         }

    //         // Ensure the image exists before proceeding
    //         if (Storage::disk('public')->exists('/images/products/' .$request->image)) {
    //             $optimizedPath = Storage::disk('public')->path('images/optimize_images/'.$request->image);
    //              // Copy the image to the new location
    //             copy($pathToImage, $optimizedPath);

    //             // Now process the copied image
    //             $process = new Process(['jpegoptim', '--max=75', $optimizedPath]);
    //             $process->run();
    //             // Check if the process was successful
    //             if (!$process->isSuccessful()) {
    //                 return  $this->notFoundImage();
    //             }

    //             // Set headers for the image response
    //             $headers = array(
    //                 'Content-Type'        => 'image/'.strtolower(pathinfo($request->image,PATHINFO_EXTENSION)), // Assuming it's a JPEG, you can change as per your image type
    //                 'Content-Description' => $request->image,
    //                  'Cache-Control'      => 'public, max-age=604800',
    //             );

    //             // Show the optimized image path
    //             return response()->file($optimizedPath,$headers)->deleteFileAfterSend(true);

    //         } else {
    //            return  $this->notFoundImage();
    //         }
    //     }

    //     return  $this->notFoundImage();
    }

    public function getInventoryBySubDepartment(Request $request,inventory $inventory)
    {
        $inventory = $inventory->getInventoryBySubDepartment($request->department, $request->subdepartment);
        return response()->json($inventory);
    }
}
