<?php

namespace App\Support;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;

/** Decorates the file loader: admin overrides (UiStrings) win over lang/*.php for the editable groups. */
class OverrideTranslationLoader implements Loader
{
    public function __construct(protected Loader $inner) {}

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->inner->load($locale, $group, $namespace);
        if (($namespace === null || $namespace === '*') && isset(UiStrings::GROUPS[$group])) {
            foreach (UiStrings::overrides($locale)[$group] ?? [] as $key => $value) {
                Arr::set($lines, $key, $value);
            }
        }

        return $lines;
    }

    public function addNamespace($namespace, $hint)
    {
        $this->inner->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->inner->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->inner->namespaces();
    }
}
