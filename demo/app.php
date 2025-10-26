<?php

namespace Syntaxx\PHPX\Demo;

use Syntaxx\PHPX\Framework\Component;
use Syntaxx\PHPX\Framework\Runtime;
use Syntaxx\PHPX\Framework\Document;

require_once __DIR__ . '/../src/bootstrap.php';

function MyApp()
{
    return Component::create("div", [], [
        Component::create("h1", [], ["Counters that update separately"]),
        Component::create("MyButton", [], [])
    ]);
}

function MyButton()
{
    [$count, $setCount] = useState(0);
    $handleClick = function () use ($count, $setCount) {
        $setCount($count + 1);
    };
    return Component::create("button", ["onClick" => $handleClick], [" Clicked ", $count, "times "]);
}

$root = Runtime::createRoot(Document::document()->getElementById('root'));
$root->render(
    Component::create("StrictMode", [], [
        Component::create("MyApp", [], [])
    ])
);
