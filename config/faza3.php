<?php

return [
    /*
     * FAZA 3 (rad operatera, obračun iz intervala) je u probnom radu i vidi ga
     * samo qla.dev korisnik (User::isQlaDevUser). Dodatni korisnici za lokalni
     * test idu kao korisnička imena odvojena zarezom, npr. FAZA3_PREVIEW_USERS=aki.admin.
     */
    'preview_users' => array_values(array_filter(array_map(
        static fn (string $username): string => strtolower(trim($username)),
        explode(',', (string) env('FAZA3_PREVIEW_USERS', ''))
    ))),
];
