<?php

namespace App\Policies;

/** Läufe gehören dem Mandanten; Anlegen braucht catalog.manage (siehe CatalogPolicy). */
class TypeMigrationRunPolicy extends CatalogPolicy {}
