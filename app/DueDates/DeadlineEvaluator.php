<?php

namespace App\DueDates;

use App\Instruments\InstrumentManager;
use App\Maintenance\MaintenanceManager;
use App\Models\Device;
use App\Models\MaintenancePlan;
use App\Models\MeasuringInstrument;
use App\Models\Warranty;
use App\Warranty\WarrantyManager;

/**
 * Bewertet alle Fristen neu (Job `deadlines:evaluate`, stündlich): Pläne und Messmittel. Stündlich, weil der Tageswechsel je Standort in dessen
 * Zeitzone liegt; die Bewertung ist idempotent, ein unveränderter Status erzeugt kein Ereignis. Der Job erzeugt keine Aufgaben (das tut
 * `maintenance:generate`), er hält nur den gespeicherten Status aktuell.
 */
class DeadlineEvaluator
{
    public function __construct(private readonly MaintenanceManager $maintenance, private readonly InstrumentManager $instruments, private readonly DueDateStore $store, private readonly WarrantyManager $warranties) {}

    /** @return array{plans: int, instruments: int, warranties: int, removed: int} */
    public function evaluateAll(): array
    {
        $plans = [];
        MaintenancePlan::query()->where('active', true)->with(['device.site', 'requirement'])->each(function (MaintenancePlan $plan) use (&$plans) {
            if (! $plan->device->isDecommissioned()) {
                $this->maintenance->syncDueDate($plan);
                $plans[] = $plan->id;
            }
        });
        $instruments = [];
        MeasuringInstrument::query()->whereNull('retired_on')->each(function (MeasuringInstrument $i) use (&$instruments) {
            $this->instruments->syncDueDate($i);
            $instruments[] = $i->id;
        });
        $warranties = [];
        Warranty::query()->with('extensions')->each(function (Warranty $w) use (&$warranties) {
            $this->warranties->sync($w);
            $warranties[] = $w->id;
        });
        $removed = $this->store->prune('maintenance_plan', $plans) + $this->store->prune('instrument', $instruments) + $this->store->prune('warranty', $warranties);

        return ['plans' => count($plans), 'instruments' => count($instruments), 'warranties' => count($warranties), 'removed' => $removed];
    }

    /** Nach einem Statuswechsel des Geräts (z. B. Außerbetriebnahme) die Fristen des Geräts bereinigen. */
    public function forDevice(Device $device): void
    {
        MaintenancePlan::query()->where('device_id', $device->id)->with(['device.site', 'requirement'])->each(fn (MaintenancePlan $p) => $this->maintenance->syncDueDate($p));
    }
}
