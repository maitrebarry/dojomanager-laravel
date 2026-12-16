<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\DiscipleGradeController;
use App\Models\Disciple;
use App\Models\DiscipleGradeHistorique;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Remet la date de la session pour les grades obtenus à une passation clôturée, quand une mise
 * à jour manuelle avait inscrit la date du jour (historique des grades et date du grade actuel).
 */
class FixGradeSessionDates extends Command
{
    protected $signature = 'grades:dates-sessions {--dry-run : Afficher sans modifier}';

    protected $description = "Remet la date de la session pour les grades obtenus à une passation clôturée";

    public function handle(): int
    {
        $ids = DB::table('grade_passage_candidates')->where('candidate_type', 'DISCIPLE')->where('resultat', 'ADMIS')
            ->whereNotNull('source_id')->distinct()->pluck('source_id');
        $fixed = 0;

        foreach (DiscipleGradeController::sessionDates($ids) as $key => $date) {
            [$discipleId, $gradeId] = array_map('intval', explode('-', $key));
            $histo = DiscipleGradeHistorique::where('disciple_id', $discipleId)->where('grade_id', $gradeId)->first();
            $disciple = Disciple::find($discipleId);
            if (!$histo || !$disciple || $histo->date_obtention?->format('Y-m-d') === $date) {
                continue;
            }
            $this->line(sprintf('%s %s : %s → %s', $disciple->prenom, $disciple->nom, $histo->date_obtention?->format('d/m/Y') ?? '—', date('d/m/Y', strtotime($date))));
            if (!$this->option('dry-run')) {
                $histo->update(['date_obtention' => $date]);
                if ((int) $disciple->grade_id === $gradeId) {
                    $disciple->update(['date_obtention_grade' => $date]);
                }
            }
            $fixed++;
        }

        $this->info(($this->option('dry-run') ? 'À corriger : ' : 'Corrigés : ') . $fixed);

        return self::SUCCESS;
    }
}
