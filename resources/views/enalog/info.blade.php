@php
    $pages = [
        'about' => 'O aplikaciji',
        'support' => 'Podrška',
        'privacy' => 'Politika privatnosti',
        'terms' => 'Uslovi korištenja',
        'delete-account' => 'Brisanje računa',
    ];
@endphp
<!doctype html>
<html lang="bs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#192c42">
    <title>{{ $pages[$page] }} · eNalog</title>
    <style>
        * {box-sizing:border-box}
        body {margin:0;background:#f3f6f9;color:#1d3045;font:1.05rem/1.65 system-ui,sans-serif}
        header {color:white;background:linear-gradient(118deg,#15263a,#364e68)}
        .wrap {width:min(100% - 40px, 820px);margin:auto}
        nav,footer {display:flex;gap:8px 20px;flex-wrap:wrap;align-items:center}
        nav {padding:22px 0;font-size:.94rem}
        a {color:#18588c;text-underline-offset:4px;overflow-wrap:anywhere}
        nav a {color:#deebf8;text-decoration:none}
        nav a:hover,nav [aria-current] {text-decoration:underline;color:white}
        .brand {font-size:1.55rem;font-weight:800;letter-spacing:-.05em;color:white;margin-right:auto}
        h1,h2 {line-height:1.15;letter-spacing:-.035em}
        h1 {font-size:clamp(2rem,6vw,3.6rem);margin:0;padding:42px 0 56px}
        h2 {font-size:1.35rem;margin:1.65em 0 .5em}
        p {margin:.6em 0}
        li {margin:.55em 0}
        ul,ol {padding-left:1.35em}
        article {background:white;border:1px solid #dbe3ed;border-radius:20px;padding:clamp(20px,5vw,48px);margin-top:-22px}
        article>:first-child {margin-top:0}
        .lead {font-size:1.18rem}
        .muted,footer {color:#50627a;font-size:.93rem}
        address {font-style:normal;margin-top:2em;border-top:1px solid #dbe3ed;padding-top:1.4em}
        footer {padding:22px 0 40px}
        footer span {margin-right:auto}
        @media(max-width:680px){.brand{width:100%}nav{gap:10px 16px}h1{padding-top:20px}}
    </style>
</head>
<body>
<header>
    <div class="wrap">
        <nav aria-label="Informacije o aplikaciji">
            <a class="brand" href="/about">eNalog</a>
            @foreach ($pages as $slug => $label)
                <a href="/{{ $slug }}" @if($slug === $page) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <h1>{{ $pages[$page] }}</h1>
    </div>
</header>
<main class="wrap">
    <article>
        @switch($page)
            @case('about')
                <p class="lead">Trendy CNC i qla.dev zajedno su razvili eNalog, poslovnu platformu za praćenje narudžbi, radnih naloga i obrade dokumenata.</p>
                <h2>Od narudžbe do radnog naloga</h2>
                <p>Pronađi narudžbu po broju ili dobavljaču. Provjeri iznos i broj pozicija, zatim u radnim nalozima pogledaj šta je još u radu i šta je zaključeno.</p>
                <h2>Obrada dokumenata</h2>
                <p>U AI skenovima prati obradu računa i otpremnica. Ako obrada ne uspije, otvori zapis i provjeri razlog greške.</p>
                <h2>Pitaj Saru</h2>
                <p>„Koliko je naloga otvoreno?“ ili „Prikaži broj narudžbi po mjesecima.“ Sara može prikazati rezultate u tabeli ili na grafikonu. Raniji razgovori dostupni su u historiji.</p>
                <p>Za pristup ti treba račun koji je odobrila tvoja organizacija. <a href="/support">Pomoć pri prijavi</a></p>
                @break
            @case('support')
                <p class="lead">Za pomoć oko prijave, podataka ili rada aplikacije javi se timu qla.dev.</p>
                <h2>Ne mogu se prijaviti</h2>
                <p>Upiši korisničko ime ili e-mail adresu i lozinku za eNalog. Ako koristiš Apple ili Google, odaberi račun povezan s tvojim profilom. Za otvaranje računa ili obnovu pristupa obrati se administratoru svoje organizacije.</p>
                <h2>Nedostaje narudžba ili nalog</h2>
                <p>Obriši tekst pretrage, odaberi „Svi“ i osvježi listu. Provjeri i odabranog dobavljača. Ako zapis i dalje nedostaje, zamoli administratora da provjeri dozvole tvog računa.</p>
                <h2>Kako prijaviti problem</h2>
                <p>Navedi model uređaja, verziju aplikacije, vrijeme i korake nakon kojih je došlo do greške. Prije slanja snimka ekrana prekrij lične podatke i podatke o poslovanju. Ne šalji lozinku, kod za prijavu ili poslovne dokumente.</p>
                <p>Za gašenje pristupa pogledaj <a href="/delete-account">kako zatražiti brisanje računa</a>.</p>
                @break
            @case('privacy')
                <p class="muted">Ažurirano 30. decembra 2026.</p>
                <p class="lead">Ova politika objašnjava kako eNalog obrađuje lične podatke pri korištenju mobilne aplikacije i web platforme koju su razvili Trendy CNC i qla.dev.</p>
                <h2>Ko je odgovoran za podatke</h2>
                <p>Organizacija koja ti daje pristup određuje svrhu korištenja svojih poslovnih evidencija i kome su dostupne. Za pitanja o tim evidencijama obrati se njenom administratoru. Za tehničku podršku i zahtjeve u vezi s privatnošću kontaktiraj qla.dev na <a href="mailto:info@qla.dev">info@qla.dev</a>.</p>
                <h2>Šta obrađujemo i zašto</h2>
                <ul>
                    <li><strong>Račun i prijava.</strong> Ime, korisničko ime, e-mail, zaštićeni zapis lozinke, uloga i podaci o sesiji služe za provjeru identiteta i kontrolu pristupa. Pri povezivanju s Appleom ili Googleom obrađujemo identifikator računa, dostupnu e-mail adresu i podatke potrebne za održavanje ili opoziv veze.</li>
                    <li><strong>Poslovne evidencije.</strong> Za prikaz i obradu dokumenata koristimo podatke o narudžbama, partnerima, radnim nalozima, datotekama i rezultatima skeniranja. Dokumenti mogu sadržavati imena i kontakt podatke drugih osoba.</li>
                    <li><strong>Razgovori sa Sarom.</strong> Pitanja, odgovore i grafikone povezujemo s računom kako bi se razgovor mogao nastaviti. Pri odgovaranju koristimo i do pet prethodnih razmjena iz istog razgovora. Kad prijaviš odgovor, čuvamo taj odgovor, razlog prijave i oznaku tvog računa kako bismo ga pregledali.</li>
                    <li><strong>Rad aplikacije.</strong> Za sigurnost, ispravke grešaka i isporuku ažuriranja mogu se obrađivati IP adresa, vrijeme zahtjeva, platforma, verzija aplikacije i tehnički zapisi grešaka. Web koristi kolačiće za sesiju i zaštitu zahtjeva.</li>
                    <li><strong>Podrška.</strong> Kad nam se javiš, koristimo tvoje kontakt podatke i sadržaj poruke kako bismo riješili zahtjev.</li>
                </ul>
                <h2>Obrada uz pomoć umjetne inteligencije</h2>
                <p>Za odgovore Sare prosljeđujemo pitanje, kontekst razgovora i podatke relevantne za odgovor putem usluge <a href="https://openrouter.ai/privacy">OpenRouter</a> odabranom pružaocu AI modela. Pri AI obradi dokumenata odabranom pružaocu mogu se dostaviti sadržaj dokumenta i podaci potrebni za prepoznavanje. Nemoj unositi lozinke, privatne identifikacijske brojeve ili podatke za koje nemaš odobrenje. Provjeri rezultate prije upotrebe.</p>
                <h2>Pravni osnov i primaoci</h2>
                <p>Ovisno o svrsi, obrada se zasniva na izvršavanju ugovornih obaveza, zakonskim obavezama, opravdanom interesu za sigurnost i pouzdan rad usluge ili saglasnosti kada je potrebna. Organizacija koja vodi poslovne evidencije može dati više informacija o osnovu obrade pojedine evidencije.</p>
                <p>Pristup mogu imati ovlašteni korisnici organizacije, tehnička podrška i pružaoci usluga hostinga, prijave i AI obrade u obimu potrebnom za te usluge. Neki pružaoci mogu obrađivati podatke izvan Bosne i Hercegovine. Za informacije o mjestu obrade i zaštitnim mjerama za pojedinu uslugu kontaktiraj nas.</p>
                <h2>Koliko dugo čuvamo podatke</h2>
                <p>Profil i povezani razgovori čuvaju se dok su potrebni za pružanje usluge i vođenje evidencija. Mobilni pristupni token vrijedi najduže 30 dana i opoziva se pri uspješnoj odjavi. Tehnički zapisi i poruke podršci čuvaju se prema potrebama sigurnosti i rješavanja zahtjeva. Poslovna dokumentacija može ostati u evidenciji organizacije i nakon brisanja profila zbog zakonskih obaveza.</p>
                <h2>Tvoja prava</h2>
                <p>Možeš zatražiti pristup, ispravku ili <a href="/delete-account">brisanje podataka</a>, a kada su ispunjeni uslovi i ograničenje obrade ili prijenos podataka. Možeš uložiti prigovor ili povući ranije datu saglasnost bez uticaja na zakonitost prethodne obrade. Zahtjev pošalji na kontakt ispod. Imaš pravo obratiti se i <a href="https://www.azlp.ba/">Agenciji za zaštitu ličnih podataka u BiH</a>.</p>
                @break
            @case('terms')
                <p class="muted">Ažurirano 21. decembra 2026.</p>
                <p class="lead">eNalog je poslovna platforma koju su zajedno razvili Trendy CNC i qla.dev. Namijenjena je korisnicima kojima je organizacija odobrila pristup.</p>
                <h2>Korištenje računa</h2>
                <p>Koristi vlastiti račun u okviru dodijeljenih ovlaštenja. Čuvaj lozinku i uređaj. Ako posumnjaš da neko drugi koristi tvoj račun, odmah se javi administratoru ili <a href="/support">podršci</a>.</p>
                <h2>Poslovni podaci</h2>
                <p>Pristupaj samo podacima koji su potrebni za tvoj posao. Ne dijeli dokumente, izvještaje, snimke ekrana i sadržaj razgovora s neovlaštenim osobama. Dokumente šalji na obradu samo uz odgovarajuće ovlaštenje.</p>
                <h2>Tačnost i dostupnost</h2>
                <p>Podaci zavise od povezanih sistema i vremena posljednjeg osvježavanja. AI skenovi i odgovori Sare mogu sadržavati greške. Prije poslovne odluke provjeri podatke u izvornoj evidenciji ili dokumentu.</p>
                <h2>Prestanak pristupa</h2>
                <p>Organizacija upravlja dozvolama i može ograničiti pristup kada prestane potreba za njim ili je ugrožena sigurnost. Pogledaj <a href="/privacy">politiku privatnosti</a> i <a href="/delete-account">postupak brisanja računa</a>.</p>
                @break
            @case('delete-account')
                <p class="lead">Za brisanje računa i povezanih ličnih podataka pošalji zahtjev timu qla.dev. Zahtjev možeš poslati i ako više nemaš pristup aplikaciji.</p>
                <ol>
                    <li><a href="mailto:info@qla.dev?subject=eNalog%20-%20brisanje%20ra%C4%8Duna">Pošalji zahtjev za brisanje računa</a> s adrese povezane s računom, ako joj imaš pristup.</li>
                    <li>Navedi korisničko ime i organizaciju. Ne šalji lozinku, sigurnosne kodove ili kopije dokumenata.</li>
                    <li>Podrška će s tobom i po potrebi s administratorom provjeriti identitet, obraditi zahtjev i javiti ishod.</li>
                </ol>
                <h2>Šta se briše</h2>
                <p>Zahtjev obuhvata korisnički profil, pristupne tokene, povezane načine prijave i sačuvane razgovore sa Sarom. Možeš zatražiti i brisanje samo određenih podataka.</p>
                <p>Odjava ili uklanjanje aplikacije s uređaja ne briše račun. Nakon brisanja računa prestaje pristup platformi. Poslovni dokumenti i zapisi koje je organizacija dužna čuvati mogu ostati u njenim evidencijama.</p>
                @break
        @endswitch
        <address>
            <strong>qla.dev</strong> · <a href="mailto:info@qla.dev">info@qla.dev</a> · <a href="tel:+387671046240">+387 67 10 46 240</a><br>
            Braće Mulić 81, 71000 Sarajevo, Bosna i Hercegovina
        </address>
    </article>
</main>
<footer class="wrap">
    <span>eNalog · Trendy CNC i <a href="https://qla.dev/">qla.dev</a></span>
    <a href="/support">Kontaktiraj podršku</a>
</footer>
</body>
</html>
