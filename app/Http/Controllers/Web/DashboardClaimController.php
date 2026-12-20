<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Carbon\Carbon;

class DashboardClaimController extends Controller
{
    public function index(Request $request)
    {
        $budget_year_select = DB::table('budget_year')
            ->select('LEAVE_YEAR_ID', 'LEAVE_YEAR_NAME')
            ->orderByDesc('LEAVE_YEAR_ID')
            ->limit(5)
            ->get();
        $budget_year_now = DB::table('budget_year')
            ->whereDate('DATE_END', '>=', date('Y-m-d'))
            ->whereDate('DATE_BEGIN', '<=', date('Y-m-d'))
            ->value('LEAVE_YEAR_ID');
        $budget_year = $request->budget_year ?: $budget_year_now;
        $year_data = DB::table('budget_year')
            ->whereIn('LEAVE_YEAR_ID', [$budget_year, $budget_year - 4])
            ->pluck('DATE_BEGIN', 'LEAVE_YEAR_ID');
        $start_date   = $year_data[$budget_year]     ?? null;
        $start_date_y = $year_data[$budget_year - 4] ?? null;
        $end_date = DB::table('budget_year')
            ->where('LEAVE_YEAR_ID', $budget_year)
            ->value('DATE_END');

        $today = Carbon::today()->toDateString();
        if ($today > $end_date) {
            $calc_end_date = $end_date;
        } else {
            $calc_end_date = $today;
        }
        $diff_days = Carbon::parse($start_date)->diffInDays(Carbon::parse($calc_end_date)) + 1;

        $total = DB::table('claim_opd')
            ->whereBetween('vstdate', [$today, $today])
            ->selectRaw("
                COALESCE(SUM(CASE WHEN claim_group = 'ppfs' THEN visit_total ELSE 0 END), 0) AS visit_ppfs,
                COALESCE(SUM(CASE WHEN claim_group = 'ppfs' THEN inc_total   ELSE 0 END), 0) AS inc_ppfs,
                COALESCE(SUM(CASE WHEN claim_group = 'ppfs' THEN visit_claim ELSE 0 END), 0) AS visit_ppfs_claim,
                COALESCE(SUM(CASE WHEN claim_group = 'ppfs' THEN inc_claim   ELSE 0 END), 0) AS inc_ppfs_claim,
                COALESCE(SUM(CASE WHEN claim_group = 'ppfs' THEN inc_receive ELSE 0 END), 0) AS inc_ppfs_receive,
                COALESCE(SUM(CASE WHEN claim_group = 'uccr' THEN visit_total ELSE 0 END), 0) AS visit_ucs_cr,
                COALESCE(SUM(CASE WHEN claim_group = 'uccr' THEN inc_total   ELSE 0 END), 0) AS inc_uccr,
                COALESCE(SUM(CASE WHEN claim_group = 'uccr' THEN visit_claim ELSE 0 END), 0) AS visit_ucs_cr_claim,
                COALESCE(SUM(CASE WHEN claim_group = 'uccr' THEN inc_claim   ELSE 0 END), 0) AS inc_uccr_claim,
                COALESCE(SUM(CASE WHEN claim_group = 'uccr' THEN inc_receive ELSE 0 END), 0) AS inc_uccr_receive,
                COALESCE(SUM(CASE WHEN claim_group = 'herb' THEN visit_total ELSE 0 END), 0) AS visit_ucs_herb,
                COALESCE(SUM(CASE WHEN claim_group = 'herb' THEN inc_total   ELSE 0 END), 0) AS inc_herb,
                COALESCE(SUM(CASE WHEN claim_group = 'herb' THEN visit_claim ELSE 0 END), 0) AS visit_ucs_herb_claim,
                COALESCE(SUM(CASE WHEN claim_group = 'herb' THEN inc_claim   ELSE 0 END), 0) AS inc_herb_claim,
                COALESCE(SUM(CASE WHEN claim_group = 'herb' THEN inc_receive ELSE 0 END), 0) AS inc_herb_receive
            ")->first();

        $card = [
            'visit_ppfs'           => (int) ($total->visit_ppfs ?? 0),
            'inc_ppfs'             => (float) ($total->inc_ppfs ?? 0),
            'visit_ppfs_claim'     => (int) ($total->visit_ppfs_claim ?? 0),
            'inc_ppfs_claim'       => (float) ($total->inc_ppfs_claim ?? 0),
            'inc_ppfs_receive'     => (float) ($total->inc_ppfs_receive ?? 0),
            'visit_ucs_cr'         => (int) ($total->visit_ucs_cr ?? 0),
            'inc_uccr'             => (float) ($total->inc_uccr ?? 0),
            'visit_ucs_cr_claim'   => (int) ($total->visit_ucs_cr_claim ?? 0),
            'inc_uccr_claim'       => (float) ($total->inc_uccr_claim ?? 0),
            'inc_uccr_receive'     => (float) ($total->inc_uccr_receive ?? 0),
            'visit_ucs_herb'       => (int) ($total->visit_ucs_herb ?? 0),
            'inc_herb'             => (float) ($total->inc_herb ?? 0),
            'visit_ucs_herb_claim' => (int) ($total->visit_ucs_herb_claim ?? 0),
            'inc_herb_claim'       => (float) ($total->inc_herb_claim ?? 0),
            'inc_herb_receive'     => (float) ($total->inc_herb_receive ?? 0),
        ];

        $hospitalSummary = DB::table('hospital_config')
            ->leftJoin('claim_opd', function ($join) use ($today) {
                $join->on('hospital_config.hospcode', '=', 'claim_opd.hospcode')
                    ->whereBetween('claim_opd.vstdate', [$today, $today]);
            })
            ->select(
                'hospital_config.hospcode',
                'hospital_config.hospname',
                DB::raw('(SELECT MAX(updated_at) FROM claim_opd WHERE claim_opd.hospcode = hospital_config.hospcode) AS last_updated_at'),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'ppfs' THEN claim_opd.visit_total ELSE 0 END), 0) AS visit_ppfs"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'ppfs' THEN claim_opd.inc_total   ELSE 0 END), 0) AS inc_ppfs"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'ppfs' THEN claim_opd.visit_claim ELSE 0 END), 0) AS visit_ppfs_claim"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'ppfs' THEN claim_opd.inc_claim   ELSE 0 END), 0) AS inc_ppfs_claim"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'ppfs' THEN claim_opd.inc_receive ELSE 0 END), 0) AS inc_ppfs_receive"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'uccr' THEN claim_opd.visit_total ELSE 0 END), 0) AS visit_ucs_cr"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'uccr' THEN claim_opd.inc_total   ELSE 0 END), 0) AS inc_uccr"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'uccr' THEN claim_opd.visit_claim ELSE 0 END), 0) AS visit_ucs_cr_claim"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'uccr' THEN claim_opd.inc_claim   ELSE 0 END), 0) AS inc_uccr_claim"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'uccr' THEN claim_opd.inc_receive ELSE 0 END), 0) AS inc_uccr_receive"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'herb' THEN claim_opd.visit_total ELSE 0 END), 0) AS visit_ucs_herb"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'herb' THEN claim_opd.inc_total   ELSE 0 END), 0) AS inc_herb"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'herb' THEN claim_opd.visit_claim ELSE 0 END), 0) AS visit_ucs_herb_claim"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'herb' THEN claim_opd.inc_claim   ELSE 0 END), 0) AS inc_herb_claim"),
                DB::raw("COALESCE(SUM(CASE WHEN claim_opd.claim_group = 'herb' THEN claim_opd.inc_receive ELSE 0 END), 0) AS inc_herb_receive")
            )
            ->groupBy('hospital_config.hospcode', 'hospital_config.hospname')
            ->orderBy('hospital_config.hospcode')
            ->get();

        $update_at10985 = DB::table('claim_opd')->where('hospcode', '10985')->max('updated_at');
        $update_at10986 = DB::table('claim_opd')->where('hospcode', '10986')->max('updated_at');
        $update_at10987 = DB::table('claim_opd')->where('hospcode', '10987')->max('updated_at');
        $update_at10988 = DB::table('claim_opd')->where('hospcode', '10988')->max('updated_at');
        $update_at10989 = DB::table('claim_opd')->where('hospcode', '10989')->max('updated_at');
        $update_at10990 = DB::table('claim_opd')->where('hospcode', '10990')->max('updated_at');
        $update_at10703 = DB::table('claim_opd')->where('hospcode', '10703')->max('updated_at');

        $total_10985 = $this->getHospitalSummary('10985', $start_date, $end_date);
        $total_10986 = $this->getHospitalSummary('10986', $start_date, $end_date);
        $total_10987 = $this->getHospitalSummary('10987', $start_date, $end_date);
        $total_10988 = $this->getHospitalSummary('10988', $start_date, $end_date);
        $total_10989 = $this->getHospitalSummary('10989', $start_date, $end_date);
        $total_10990 = $this->getHospitalSummary('10990', $start_date, $end_date);
        $total_10703 = $this->getHospitalSummary('10703', $start_date, $end_date);

        return view('dashboard_claim', array_merge(
            $card,
            compact(
                'budget_year_select',
                'budget_year',
                'diff_days',
                'update_at10985', 'total_10985',
                'update_at10986', 'total_10986',
                'update_at10987', 'total_10987',
                'update_at10988', 'total_10988',
                'update_at10989', 'total_10989',
                'update_at10990', 'total_10990',
                'update_at10703', 'total_10703',
                'hospitalSummary'
            )
        ));
    }

    private function getHospitalSummary(string $hospcode, ?string $start_date, ?string $end_date)
    {
        return collect(DB::select("
            SELECT MIN(CASE
                WHEN MONTH(vstdate)=10 THEN CONCAT('ต.ค. ', RIGHT(YEAR(vstdate)+543, 2))
                WHEN MONTH(vstdate)=11 THEN CONCAT('พ.ย. ', RIGHT(YEAR(vstdate)+543, 2))
                WHEN MONTH(vstdate)=12 THEN CONCAT('ธ.ค. ', RIGHT(YEAR(vstdate)+543, 2))
                WHEN MONTH(vstdate)=1  THEN CONCAT('ม.ค. ', RIGHT(YEAR(vstdate)+543, 2))
                WHEN MONTH(vstdate)=2  THEN CONCAT('ก.พ. ', RIGHT(YEAR(vstdate)+543, 2))
                WHEN MONTH(vstdate)=3  THEN CONCAT('มี.ค. ', RIGHT(YEAR(vstdate)+543, 2))
                WHEN MONTH(vstdate)=4  THEN CONCAT('เม.ย. ', RIGHT(YEAR(vstdate)+543, 2))
                WHEN MONTH(vstdate)=5  THEN CONCAT('พ.ค. ', RIGHT(YEAR(vstdate)+543, 2))
                WHEN MONTH(vstdate)=6  THEN CONCAT('มิ.ย. ', RIGHT(YEAR(vstdate)+543, 2))
                WHEN MONTH(vstdate)=7  THEN CONCAT('ก.ค. ', RIGHT(YEAR(vstdate)+543, 2))
                WHEN MONTH(vstdate)=8  THEN CONCAT('ส.ค. ', RIGHT(YEAR(vstdate)+543, 2))
                WHEN MONTH(vstdate)=9  THEN CONCAT('ก.ย. ', RIGHT(YEAR(vstdate)+543, 2))
            END) AS month,
            COALESCE(SUM(CASE WHEN claim_group = 'ppfs' THEN visit_total ELSE 0 END), 0) AS visit_ppfs,
            COALESCE(SUM(CASE WHEN claim_group = 'ppfs' THEN inc_total   ELSE 0 END), 0) AS inc_ppfs,
            COALESCE(SUM(CASE WHEN claim_group = 'ppfs' THEN visit_claim ELSE 0 END), 0) AS visit_ppfs_claim,
            COALESCE(SUM(CASE WHEN claim_group = 'ppfs' THEN inc_claim   ELSE 0 END), 0) AS inc_ppfs_claim,
            COALESCE(SUM(CASE WHEN claim_group = 'ppfs' THEN inc_receive ELSE 0 END), 0) AS inc_ppfs_receive,
            COALESCE(SUM(CASE WHEN claim_group = 'uccr' THEN visit_total ELSE 0 END), 0) AS visit_ucs_cr,
            COALESCE(SUM(CASE WHEN claim_group = 'uccr' THEN inc_total   ELSE 0 END), 0) AS inc_uccr,
            COALESCE(SUM(CASE WHEN claim_group = 'uccr' THEN visit_claim ELSE 0 END), 0) AS visit_ucs_cr_claim,
            COALESCE(SUM(CASE WHEN claim_group = 'uccr' THEN inc_claim   ELSE 0 END), 0) AS inc_uccr_claim,
            COALESCE(SUM(CASE WHEN claim_group = 'uccr' THEN inc_receive ELSE 0 END), 0) AS inc_uccr_receive,
            COALESCE(SUM(CASE WHEN claim_group = 'herb' THEN visit_total ELSE 0 END), 0) AS visit_ucs_herb,
            COALESCE(SUM(CASE WHEN claim_group = 'herb' THEN inc_total   ELSE 0 END), 0) AS inc_herb,
            COALESCE(SUM(CASE WHEN claim_group = 'herb' THEN visit_claim ELSE 0 END), 0) AS visit_ucs_herb_claim,
            COALESCE(SUM(CASE WHEN claim_group = 'herb' THEN inc_claim   ELSE 0 END), 0) AS inc_herb_claim,
            COALESCE(SUM(CASE WHEN claim_group = 'herb' THEN inc_receive ELSE 0 END), 0) AS inc_herb_receive
            FROM claim_opd
            WHERE vstdate BETWEEN ? AND ?
            AND hospcode = ?
            GROUP BY YEAR(vstdate), MONTH(vstdate)
            ORDER BY YEAR(vstdate), MONTH(vstdate)
        ", [$start_date, $end_date, $hospcode]));
    }
}
