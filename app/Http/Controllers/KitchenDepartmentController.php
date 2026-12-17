<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\bank;
use App\KitchenDepartment;




class KitchenDepartmentController extends Controller
{
    public function index(KitchenDepartment $kitchenDepartment)
    {
        $departments = $kitchenDepartment->getDepartments(session('company_id'));
        $general =  $kitchenDepartment->getgeneral();
        $details =  $kitchenDepartment->getdetails();
        return view("v2.kitchen-departments.list",compact('departments','details','general'));
    }

    public function store(Request $request,KitchenDepartment $kitchenDepartment)
    {
        $departIds = $kitchenDepartment->ownDepartmentIds($request->depart);
        if (empty($departIds) || trim((string) $request->deptname) === '') {
            return '';
        }

        $items = [
            'kitchen_department_name' => $request->deptname,
            'branch_id' => session("branch")
        ];
        $general = $kitchenDepartment->insert("kitchen_departments_general",$items);

        foreach ($departIds as $value)
        {
            $details = [
                'kitchen_depart_id' => $general,
                'inventory_department_id' => $value
            ];
            $result = $kitchenDepartment->insert("kitchen_department_details",$details);
        }

        return $general;
    }

    public function printers(Request $request,KitchenDepartment $kitchenDepartment)
    {
        abort_unless($kitchenDepartment->findOwned($request->id), 404);
        $printers = $kitchenDepartment->getPrinters($request->id);
        $department_id = $request->id;
        return view("Kitchen_Departments.printers",compact('printers','department_id'));
    }

    public function storePrinters(Request $request,KitchenDepartment $kitchenDepartment)
    {
        abort_unless($kitchenDepartment->findOwned($request->department_id), 404);
        $lan = $request->optionsRadios == "lan" ? 1 : 0;
        $bluetooth = $request->optionsRadios == "bluetooth" ? 1 : 0;
		$desktop = $request->optionsRadios == "desktop" ? 1 : 0;
		$cloud = $request->optionsRadios == "cloud" ? 1 : 0;

        if($request->mode == "insert") {
            $items = [
                'department_id' => $request->department_id,
                'printer_name' => $request->printerName,
                'LAN' => $lan,
                'bluetooth' => $bluetooth,
				'Desktop' => $desktop,
				'cloud' => $cloud,
            ];
            $result = $kitchenDepartment->insert("kitchen_department_printers", $items);
            if ($result) {
                return redirect()->back();
            }
        }else{
            $items = [
                'printer_name' => $request->printerName,
                'LAN' => $lan,
                'bluetooth' => $bluetooth,
				'Desktop' => $desktop,
				'cloud' => $cloud,
            ];

            $result = DB::table("kitchen_department_printers")
                ->where("id", $request->print_id)
                ->where("department_id", $request->department_id)
                ->update($items);
//            if ($result) {
                return redirect()->back();
//            }else{
//                return $request->print_id;
//            }
        }
    }

    public function updatedepart(KitchenDepartment $kitchenDepartment, Request $request)
    {
        if (!$kitchenDepartment->findOwned($request->departid)) {
            return 0;
        }
        $items = [
            'kitchen_department_name' => $request->departname,
        ];
        $result = $kitchenDepartment->update_depart("kitchen_departments_general", $items,$request->departid);
        return $result;

    }

    public function getKitchenDepart(KitchenDepartment $kitchenDepartment, Request $request)
    {
        if (!$kitchenDepartment->findOwned($request->departid)) {
            return [];
        }
        $result = $kitchenDepartment->getKitchenDepart($request->departid);
        return $result;
    }

    public function updateKitchenSubDepartment(KitchenDepartment $kitchenDepartment, Request $request)
    {
        $departIds = $kitchenDepartment->ownDepartmentIds($request->kdepartment);
        if (!empty($departIds) && $kitchenDepartment->findOwned($request->uhidd_id)){
            DB::transaction(function () use ($kitchenDepartment, $request, $departIds) {
                DB::table("kitchen_department_details")->where("kitchen_depart_id",$request->uhidd_id)->delete();
                foreach ($departIds as $val){
                    $kitchenDepartment->insert("kitchen_department_details", [
                        'kitchen_depart_id' => $request->uhidd_id,
                        'inventory_department_id' => $val
                    ]);
                }
            });
            return 1;
        }else{
            return 2;
        }
    }

    public function destroy(KitchenDepartment $kitchenDepartment, Request $request)
    {
        if (!$kitchenDepartment->findOwned($request->id)) {
            return response()->json(['status' => 0, 'message' => 'Kitchen department not found.'], 404);
        }
        $kitchenDepartment->deleteDepartment($request->id);
        return response()->json(['status' => 1]);
    }
}
