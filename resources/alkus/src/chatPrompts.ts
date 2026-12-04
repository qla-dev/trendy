import { BarChart3, CalendarDays, ChartLine, Truck } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

export type Prompt = { title: string; text: string; icon: LucideIcon };
type PromptEntry = [title: string, text: string];

function group(icon: LucideIcon, entries: PromptEntry[]): Prompt[] {
  return entries.map(([title, text]) => ({ title, text, icon }));
}

const groups = [
  group(CalendarDays, [
    ['Posljednja dva mjeseca', 'Uporedi posljednja dva završena mjeseca po tipu i valuti. Koliko su se promijenili zbir, broj faktura i prosječan iznos? Prikaži razliku i postotak.'],
    ['Kvartal prema prethodnom', 'Uporedi posljednja dva završena kvartala. Za svaki tip dokumenta i valutu pokaži koji je više doprinio promjeni iznosa za plaćanje.'],
    ['Isti kvartal lani', 'Uporedi posljednji završeni kvartal s istim kvartalom prethodne godine. Istakni najveće promjene u broju faktura, iznosu za plaćanje i ulaznom PDV-u po tipu i valuti.'],
    ['Ovaj mjesec istim tempom?', 'Uporedi ovaj mjesec do danas s istim brojem proteklih dana prethodnog mjeseca. Pokaži iznos za plaćanje i dnevni prosjek po tipu i valuti.'],
    ['Kvartal do danas', 'Uporedi tekući kvartal do danas s istim brojem proteklih dana istog kvartala prošle godine. Je li promjena veća u broju faktura ili prosječnom iznosu po valuti i tipu?'],
    ['Godina do danas', 'Uporedi iznose za plaćanje od početka ove godine do danas s istim periodom lani. Odvojeno po tipu i valuti prikaži razliku i mjesece koji najviše doprinose ukupnoj promjeni.'],
    ['Dvije pune godine', 'Uporedi posljednje dvije završene kalendarske godine po tipu dokumenta i valuti. Prikaži promjene iznosa, broja faktura i prosječnog iznosa, uz kratak zaključak.'],
    ['Prvo i drugo polugodište', 'Uporedi dva polugodišta prošle kalendarske godine po tipu i valuti. Pokaži je li promjena iznosa za plaćanje praćena istim smjerom promjene broja faktura.'],
  ]),
  group(ChartLine, [
    ['Trend nabavke', 'Prikaži mjesečni trend iznosa za plaćanje za nabavke u posljednjih šest završenih mjeseci, odvojeno po valuti. Označi najviši mjesec i najveću promjenu između susjednih mjeseci.'],
    ['Ubrzavaju li troškovi?', 'Uporedi prosječni mjesečni iznos računa troškova u posljednja tri završena mjeseca s prethodna tri. Po valuti pokaži koliko se promijenio mjesečni tempo.'],
    ['Kretanje ulaznog PDV-a', 'Prikaži mjesečni ulazni PDV po tipu i valuti u posljednjih 12 završenih mjeseci. Označi vrhunce i provjeri jesu li ih pratili veći iznosi za plaćanje.'],
    ['Odstupanja od prosjeka', 'Za posljednjih 12 završenih mjeseci pronađi mjesece s iznosom za plaćanje najmanje 30% iznad prosjeka grupe. Prikaži iznos i odstupanje po tipu i valuti.'],
    ['Mjesečni broj faktura', 'Grafički uporedi mjesečni broj nabavki i računa troškova u posljednjih 12 završenih mjeseci. Istakni neprekidne nizove rasta ili pada, ako postoje.'],
    ['Sezona nabavke', 'Uporedi iste mjesece posljednje dvije završene godine za nabavke po valuti. Provjeri jesu li se vrhunci ponovili u oba perioda i navedi koliko su bili iznad mjesečnog prosjeka.'],
    ['Trend prosječne fakture', 'Za posljednjih šest završenih mjeseci prikaži prosječan iznos pojedine fakture po tipu i valuti. Istakni je li rast prosjeka praćen manjim ili većim brojem faktura.'],
    ['Trend različitih dobavljača', 'Za posljednjih šest završenih mjeseci prati broj različitih dobavljača nabavke po valuti. Uporedi kretanje tog broja s iznosom nabavke po mjesecu.'],
  ]),
  group(BarChart3, [
    ['Broj ili veći iznosi?', 'Za posljednja dva završena mjeseca analiziraj promjenu iznosa za plaćanje po tipu i valuti. Koliki dio promjene dolazi od broja faktura s poznatim iznosom, a koliki od njihove prosječne vrijednosti? Navedi način računanja.'],
    ['Udio računa troškova', 'Za posljednja dva završena kvartala izračunaj udio računa troškova u ukupnom iznosu za plaćanje po valuti. Prikaži razlike u postotnim poenima.'],
    ['Veličina najveće fakture', 'Za prošli završeni kvartal izračunaj koliki udio pozitivnog iznosa za plaćanje čini najveća faktura po valuti i tipu. Usporedi ga s udjelom iz prethodnog kvartala.'],
    ['Utjecaj negativnih iznosa', 'Uporedi posljednja dva završena kvartala po valuti i tipu. Koliko je negativnih dokumenata bilo i za koliko su umanjili zbir pozitivnih iznosa za plaćanje?'],
    ['Valutna struktura faktura', 'Uporedi posljednja dva završena kvartala po učešću pojedinih valuta u broju faktura. Prikaži promjenu u postotnim poenima, odvojeno za nabavke i troškove.'],
    ['PDV prema iznosu plaćanja', 'Za posljednjih šest završenih mjeseci izračunaj omjer ulaznog PDV-a i ukupnog iznosa za plaćanje po tipu i valuti. Istakni odstupanja u omjeru i pokaži zbir oba iznosa.'],
    ['Raspon iznosa faktura', 'Uporedi najmanji, najveći i prosječan evidentirani iznos fakture u posljednja dva završena kvartala po tipu i valuti. Istakni gdje se raspon najviše povećao.'],
    ['Mjesečni udio u kvartalu', 'Za posljednja dva puna kvartala izračunaj učešće svakog od tri mjeseca u pozitivnom iznosu za plaćanje po tipu i valuti. U kojem je kvartalu iznos bio koncentrisaniji u jednom mjesecu?'],
  ]),
  group(Truck, [
    ['Koncentracija nabavke', 'Za posljednji puni kvartal izračunaj koliki udio pozitivnih iznosa nabavke po valuti otpada na najvećeg dobavljača, prva tri i sve ostale. Prikaži udjele grafički gdje ima dovoljno podataka.'],
    ['Promjene među dobavljačima', 'Uporedi vodeće dobavljače nabavke u posljednja dva puna kvartala, po valuti. Ko je ušao u prvih pet ili izašao, prema iznosu pozitivnih faktura?'],
    ['Udio najvećeg dobavljača', 'Uporedi udio najvećeg dobavljača nabavke u posljednja dva završena mjeseca po valuti. Prikaži promjenu u postotnim poenima i reci je li isti dobavljač bio na prvom mjestu.'],
    ['Manje ili više dobavljača', 'Uporedi broj različitih dobavljača i pozitivan iznos nabavke po dobavljaču između posljednja dva puna kvartala, zasebno po valuti. Prikaži apsolutne i relativne promjene.'],
    ['Koncentracija nabavke i troškova', 'Za posljednji završeni kvartal uporedi udio tri vodeća dobavljača u pozitivnim iznosima nabavki i računa troškova unutar iste valute. Gdje je koncentracija veća i za koliko?'],
    ['Vodeći dobavljači lani', 'Uporedi posljednju završenu godinu s godinom prije nje. Za dobavljače nabavke prisutne u prvih pet u obje godine pokaži promjenu udjela po valuti.'],
    ['Iznos po fakturi dobavljača', 'Za pet vodećih dobavljača nabavke u prošlom punom kvartalu uporedi ukupni iznos za plaćanje po evidentiranoj fakturi unutar iste valute. Navedi broj faktura uz prosjek i istakni najveće razlike.'],
    ['Utjecaj vodećih na zbir', 'Uporedi posljednja dva puna kvartala po valuti. Odvoji promjenu pozitivnog zbira nabavke od promjene pozitivnih iznosa kod dobavljača koji su među prvih pet u oba kvartala. Navedi koji dio promjene preostaje.'],
  ]),
];

export function pickChatPrompts(previous: Prompt[] = []): Prompt[] {
  return groups.map((prompts) => {
    const choices = prompts.filter((prompt) => !previous.includes(prompt));
    return choices[Math.floor(Math.random() * choices.length)];
  });
}
