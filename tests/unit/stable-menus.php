<?php

// Menus that did not add up in the stable check (13-12), read from the code without a panel:
// - SM-B22 the Minecraft type was asked on step 1 and again on step 2, and Proxy only on step 2;
// - SM-B23 "Add ports" was a loose + without words between Port and Extra ports;
// - SM-B24 every step saved a draft by itself ("Draft saved"), and closing asked nothing.

declare(strict_types=1);

require __DIR__.'/../bootstrap.php';

$read = fn (string $file) => (string) file_get_contents(__DIR__.'/../../'.$file);

$picker = $read('resources/views/wizard/game-picker.blade.php');
$setup = $read('src/Filament/Wizard/SetupStep.php');
check('step 1 offers every Minecraft type, Proxy too (SM-B22)', str_contains($picker, '$front = array_values($types);') && ! str_contains($picker, "array_diff(\$types, ['proxy'])"));
check('step 2 asks only the software and version, not the type again (SM-B22)', ! str_contains($setup, 'wizard.types') && ! file_exists(__DIR__.'/../../resources/views/wizard/types.blade.php'));

$server = $read('src/Filament/Wizard/ServerStep.php');
$add = substr($server, (int) strpos($server, "Action::make('add_ports')"), 700);
check('Add ports is a link with its words, not a loose + nor a bare Filament button (SM-B23)', str_contains($add, '->view(Action::LINK_VIEW)') && ! str_contains($add, '->button()'));

$maker = $read('src/Filament/Admin/Pages/ServerMaker.php');
$done = substr($maker, (int) strpos($maker, 'public function stepDone'), 300);
$page = $read('resources/views/pages/server-maker.blade.php');
check('a finished step saves nothing by itself (SM-B24)', ! str_contains($done, 'Draft::') && str_contains($maker, 'public function saveDraft'));
check('leaving the wizard with answers offers to keep a draft (SM-B24), and Create server is the only blue button (V71)', str_contains($page, 'data-simplify-unsaved="data" data-simplify-save="saveDraft" data-simplify-keep=') && str_contains($page, "['watch' => 'data', 'save' => 'saveDraft', 'keep' => "));
check('the bar no longer says Draft saved (SM-B24)', ! str_contains($page, 'draft.saved'));
check('after Create leaving asks nothing (SM-B24)', str_contains($maker, 'unsaved.done()') && str_contains($maker, 'simplify-unsaved-done'));
echo "PASS stable menus\n";
