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

    /*
     * Ponuđeni razlozi na dodir (tablet, bez tastature). „Drugo (upiši)” je uvijek tu.
     * Šifrirani zastoji dolaze iz Pantheona (tHF_SetHoldUps); `holdup_notes`
     * nemaju šifru, pa se vode pod svojim nazivom; „Ostalo” je samo za slobodan opis.
     */
    'repair_reasons' => ['Ogrebotina', 'Oštra ivica', 'Pogrešna dimenzija', 'Loš zavar', 'Deformacija', 'Loša površina', 'Nedostaje rupa ili navoj'],
    'scrap_reasons' => ['Pogrešna dimenzija', 'Pukotina', 'Loš zavar', 'Deformacija', 'Greška materijala', 'Pogrešna obrada'],
    'holdup_notes' => ['Nema materijala', 'Nema alata', 'Čekam kontrolu', 'Čekam nacrt ili program', 'Čekam viljuškar ili dizalicu', 'Nestanak struje'],
];
