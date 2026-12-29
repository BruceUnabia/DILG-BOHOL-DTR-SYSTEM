<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->renameRole('opd', 'pc', 'OPD', 'Program Coordinator');
    }

    public function down(): void
    {
        $this->renameRole('pc', 'opd', 'Program Coordinator', 'OPD');
    }

    private function renameRole(string $from, string $to, string $oldPosition, string $newPosition): void
    {
        DB::transaction(function () use ($from, $to, $oldPosition, $newPosition) {
            DB::table('users')->where('role', $from)->where('email', $from.'@dilg-demo.test')
                ->where('name', strtoupper($from).'Demo')
                ->update(['name' => strtoupper($to).'Demo', 'email' => $to.'@dilg-demo.test']);
            DB::table('employees')->whereIn('user_id', DB::table('users')->select('id')->where('role', $from))
                ->where(fn (Builder $query) => $query->where('employee_code', 'DEMO-005')->orWhere('employee_code', 'like', 'DEMO-AC-%'))
                ->where('position', $oldPosition)->update(['position' => $newPosition]);
            DB::table('users')->where('role', $from)->update(['role' => $to]);
            DB::table('audit_logs')->where('actor_role', $from)->update(['actor_role' => $to]);
        });
    }
};
