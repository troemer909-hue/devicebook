<?php

return [
    'decommissioned' => 'Außer Betrieb genommene Geräte werden nicht übergeben.',
    'target_unknown' => 'Den Zielkunden gibt es nicht oder er ist nicht zugänglich.',
    'same_organization' => 'Der Zielkunde ist der bisherige Kunde. Standortwechsel erfolgen über die Gerätedaten.',
    'site_unknown' => 'Der Standort gehört nicht zum Zielkunden oder ist nicht zugänglich.',
    'category_unknown' => 'Die Datenkategorie „:category“ gibt es nicht.',
    'open_items' => 'Es gibt offene Vorgänge (:items). Bitte abschließen oder die Übergabe mit „offene Vorgänge übergeben“ ausführen.',
    'categories' => [
        'core' => 'Stammdaten, technische Werte und Statusverlauf',
        'components' => 'Komponenten',
        'manufacturer_documents' => 'Herstellerdokumente und Konformitätsnachweise',
        'service_documents' => 'Berichte und Nachweise zu Wartung, Prüfung und Service',
        'commercial' => 'Kaufmännisches (Kaufdatum, Rechnungen, Lieferscheine)',
        'personal' => 'Personenbezogene Daten und Kundennotizen',
    ],
    'reasons' => [
        'sale' => 'Verkauf',
        'move' => 'Umzug',
        'other' => 'Sonstiges',
    ],
];
