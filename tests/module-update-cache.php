<?php
declare(strict_types=1);

require __DIR__ . '/../app/Core/ModuleUpdates.php';
use App\Core\ModuleUpdates;

function expectSame(mixed $actual, mixed $expected): void {
    if ($actual !== $expected) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}
$checks = [
    'gitdeploy' => ['state'=>'outdated','current'=>'1.6.2','latest'=>'1.6.4'],
    'removed' => ['state'=>'outdated','current'=>'1.0.0','latest'=>'2.0.0'],
];
foreach (['1.6.2'=>'outdated','1.6.3'=>'outdated','1.6.4'=>'current','1.6.5'=>'current'] as $version => $state) {
    $result = ModuleUpdates::reconcileChecks($checks, [['slug'=>'gitdeploy','version'=>$version]]);
    expectSame($result, ['gitdeploy'=>['state'=>$state,'current'=>$version,'latest'=>'1.6.4']]);
}
$checks['gitdeploy'] = ['state'=>'current','current'=>'1.6.4','latest'=>'1.6.4'];
expectSame(ModuleUpdates::reconcileChecks($checks, [['slug'=>'gitdeploy','version'=>'1.6.2']])['gitdeploy']['state'], 'outdated');
$unknown = ['gitdeploy'=>['state'=>'unknown','current'=>'1.6.2','message'=>'Offline']];
expectSame(ModuleUpdates::reconcileChecks($unknown, [['slug'=>'gitdeploy','version'=>'1.6.2']]), $unknown);
expectSame(ModuleUpdates::reconcileChecks($unknown, [['slug'=>'gitdeploy','version'=>'1.6.4']]), []);
expectSame(ModuleUpdates::reconcileChecks([], [['slug'=>'gitdeploy','version'=>'1.6.4']]), []);
echo "Module update cache tests passed.\n";
