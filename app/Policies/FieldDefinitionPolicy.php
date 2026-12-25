<?php

namespace App\Policies;

/** Regeln siehe CatalogPolicy; interne Felder sieht nur, wer content.view_internal besitzt (BasePolicy). */
class FieldDefinitionPolicy extends CatalogPolicy {}
