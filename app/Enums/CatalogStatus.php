<?php

namespace App\Enums;

enum CatalogStatus: string
{
    /** Not known to the frontend yet; never part of the manifest. */
    case Draft = 'draft';
    case Active = 'active';
    /** No longer sold, but still served so that existing designs render. */
    case Archived = 'archived';
}
