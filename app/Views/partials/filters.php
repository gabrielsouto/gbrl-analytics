<?php
/**
 * Reusable date-range filter bar.
 * @var \AnalyticsLite\Services\DateRange $range
 * @var array<string,string> $q  Extra query params to preserve (e.g. ['id'=>'3'])
 * @var string $action           Target path (e.g. '/' or '/site')
 */
use AnalyticsLite\Core\View;
use AnalyticsLite\Services\DateRange;

$presets = [
    'today' => 'Hoje', 'yesterday' => 'Ontem', 'last7' => '7 dias',
    'last30' => '30 dias', 'this_month' => 'Mês atual', 'last_month' => 'Mês anterior',
];
$q = $q ?? [];
$action = $action ?? '/';
$mk = static function (array $extra) use ($q, $action): string {
    return $action . '?' . http_build_query(array_merge($q, $extra));
};
?>
<div class="filters">
    <div class="presets">
        <?php foreach ($presets as $key => $label): ?>
            <a class="chip <?= $range->preset === $key ? 'active' : '' ?>"
               href="<?= View::e($mk(['range' => $key])) ?>"><?= View::e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <form class="custom" method="get" action="<?= View::e($action) ?>">
        <?php foreach ($q as $k => $v): ?>
            <input type="hidden" name="<?= View::e($k) ?>" value="<?= View::e($v) ?>">
        <?php endforeach; ?>
        <input type="hidden" name="range" value="custom">
        <input type="date" name="from" value="<?= View::e($range->from) ?>">
        <span>→</span>
        <input type="date" name="to" value="<?= View::e($range->to) ?>">
        <button type="submit" class="btn">Aplicar</button>
    </form>
</div>
<p class="rangelabel">Período: <strong><?= View::e($range->label()) ?></strong>
   (<?= View::e($range->from) ?> a <?= View::e($range->to) ?>) ·
   comparado com <?= View::e($range->prevFrom) ?> a <?= View::e($range->prevTo) ?></p>
