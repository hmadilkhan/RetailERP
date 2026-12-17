<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;


class KitchenDepartment extends Model
{
    public function getDepartments($company)
    {
        $result = DB::table("inventory_department")->where("company_id",$company)->get();
        return $result;
    }

    // Kitchen departments of the session branch, only if that branch belongs to the session company.
    public function getgeneral()
    {
        $result = DB::table("kitchen_departments_general as g")
            ->join("branch as b", "b.branch_id", "=", "g.branch_id")
            ->where("g.branch_id", session("branch"))
            ->where("b.company_id", session("company_id"))
            ->select("g.*")
            ->get();
        return $result;
    }

    // Mappings of this branch's kitchen departments to this company's inventory departments only.
    public function getdetails()
    {
        $result = DB::table("kitchen_department_details")
            ->join("inventory_department","inventory_department.department_id","=","kitchen_department_details.inventory_department_id")
            ->join("kitchen_departments_general as g", "g.id", "=", "kitchen_department_details.kitchen_depart_id")
            ->where("g.branch_id", session("branch"))
            ->where("inventory_department.company_id", session("company_id"))
            ->select("kitchen_department_details.*", "inventory_department.department_name")
            ->get();
        return $result;
    }

    // Kitchen department row if it sits in a branch of the session company, else null.
    public function findOwned($id)
    {
        return DB::table("kitchen_departments_general as g")
            ->join("branch as b", "b.branch_id", "=", "g.branch_id")
            ->where("g.id", $id)
            ->where("b.company_id", session("company_id"))
            ->select("g.*")
            ->first();
    }

    // Keep only inventory department ids that belong to the session company.
    public function ownDepartmentIds($ids)
    {
        $ids = array_filter((array) $ids, 'is_numeric');
        if (empty($ids)) {
            return [];
        }
        return DB::table("inventory_department")
            ->where("company_id", session("company_id"))
            ->whereIn("department_id", $ids)
            ->pluck("department_id")
            ->all();
    }

    public function insert($table,$items)
    {
        $result = DB::table($table)->insertGetId($items);
        return $result;
    }

    public function modifyPrinter($table,$items,$id)
    {
        $result = DB::table($table)->where("id",$id)->update($items);
        return $result;
    }

    public function getPrinters($id)
    {
        $result = DB::table("kitchen_department_printers")->where("department_id",$id)->get();
        return $result;
    }

    public function update_depart($table,$items,$id)
    {
        $result = DB::table($table)->where("id",$id)->update($items);
        return $result;
    }

    public function getKitchenDepart($id)
    {
        $result = DB::table("kitchen_department_details")
            ->join("inventory_department","inventory_department.department_id","=","kitchen_department_details.inventory_department_id")
            ->where("kitchen_depart_id",$id)
            ->where("inventory_department.company_id", session("company_id"))
            ->get();
        return $result;
    }

    public function deleteDepartment($id)
    {
        DB::transaction(function () use ($id) {
            DB::table("kitchen_department_printers")->where("department_id", $id)->delete();
            DB::table("kitchen_department_details")->where("kitchen_depart_id", $id)->delete();
            DB::table("kitchen_departments_general")->where("id", $id)->delete();
        });
    }


}
