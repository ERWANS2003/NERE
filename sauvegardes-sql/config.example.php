<?php

// Copie de ce fichier : C:\ProgramData\SauvegardesSQL\config.php (creee par l'installeur).

return [
    // Cle de chiffrement des mots de passe SQL (base64 de 32 octets). Generee a l'installation.
    // La changer rend illisibles les mots de passe deja enregistres.
    'cle' => '',

    // Base SQLite de l'application (serveurs, plans, historique).
    'base' => 'C:\\ProgramData\\SauvegardesSQL\\sauvegardes.sqlite',

    // Dossier des .bak vu par ce serveur (creation des sous-dossiers, taille, suppression).
    'dossier_local' => 'D:\\SauvegardesSQL',
    // Meme dossier vu par les serveurs SQL Server (partage reseau ou ils ecrivent les .bak).
    'dossier_partage' => '\\\\OUA-NM-INTRANET\\SauvegardesSQL',

    // sqlcmd.exe (Microsoft Command Line Utilities for SQL Server).
    'sqlcmd' => 'C:\\Program Files\\Microsoft SQL Server\\Client SDK\\ODBC\\170\\Tools\\Binn\\SQLCMD.EXE',

    // Active Directory, memes controleurs que l'intranet.
    'ldap_hotes' => ['10.226.70.32', '10.226.70.31'],
    'ldap_port' => 389,
    'ldap_starttls' => false,
    'ldap_domaine' => 'neremining',
    'ldap_base_dn' => 'DC=neremining,DC=com',
    // Seuls les membres (directs ou par groupes imbriques) de ce groupe peuvent se connecter.
    'groupe_autorise' => 'CN=GG-Admins-IT,OU=Groupes,DC=neremining,DC=com',

    // Une sauvegarde est signalee en retard au-dela de ce delai sans succes.
    'alerte_heures' => 36,
];
