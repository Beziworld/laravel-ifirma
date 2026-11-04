<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\IFirma')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\IFirma\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\IFirma\Exceptions')
    ->toExtend('Beziworld\IFirma\Exceptions\IFirmaException')
    ->ignoring('Beziworld\IFirma\Exceptions\IFirmaException');
