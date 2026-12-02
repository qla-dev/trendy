import { BarChart3, CalendarDays, ClipboardList, ReceiptText, ShoppingBag, Tags } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

type Prompt = { title: string; text: string; icon: LucideIcon };
const prompt = (icon: LucideIcon, title: string, text: string): Prompt => ({ title, text, icon });

export const chatPrompts = [
  prompt(ReceiptText, 'Posljednje ulazne fakture', 'Prikaži posljednjih 8 ulaznih faktura u tabeli s datumom, dobavljačem, referencom, valutom, iznosom i ključem.'),
  prompt(ShoppingBag, 'Zadnje nabavke materijala', 'Prikaži posljednjih 6 dokumenata nabavke robe i materijala tipa 1000 s dobavljačem, datumom, iznosom i ključem.'),
  prompt(ReceiptText, 'Zadnji računi troškova', 'Prikaži posljednjih 6 računa troškova tipa 1200 s dobavljačem, brojem računa, iznosom i ključem.'),
  prompt(BarChart3, 'Najveće nedavne fakture', 'Među 12 najnovijih ulaznih faktura izdvoji do tri najveća iznosa za plaćanje po valuti. Navedi iznose, dobavljače i ključeve.'),
  prompt(ReceiptText, 'Negativni iznosi', 'Među 12 najnovijih ulaznih faktura pronađi dokumente s negativnim iznosom za plaćanje. Navedi referencu, dobavljača, iznos i ključ.'),
  prompt(ReceiptText, 'Fakture bez ulaznog PDV-a', 'U 12 najnovijih ulaznih faktura izdvoji one s nultim ulaznim PDV-om. Ne ubrajaj nedostajuće vrijednosti kao nulu.'),
  prompt(ClipboardList, 'Prazne reference faktura', 'Provjeri ima li među 12 najnovijih ulaznih faktura praznih brojeva dobavljačevog računa. Za svaki takav dokument navedi ključ i dobavljača.'),
  prompt(ClipboardList, 'Ponovljene reference', 'U 12 najnovijih ulaznih faktura provjeri ponavlja li se ista neprazna referenca kod istog dobavljača. Za svako ponavljanje navedi ključeve.'),
  prompt(BarChart3, 'Najčešći dobavljači', 'Grupiši 12 najnovijih ulaznih faktura po dobavljaču i prikaži broj dokumenata za svakog dobavljača. Naznači da je riječ o uzorku.'),
  prompt(BarChart3, 'Nabavke po dobavljaču', 'Među 12 najnovijih nabavki tipa 1000 saberi iznos za plaćanje po dobavljaču i valuti. Prikaži do tri najveća zbira po valuti.'),
  prompt(ReceiptText, 'Dokumenti u stranim valutama', 'Među 12 najnovijih ulaznih faktura izdvoji dokumente s valutom različitom od KM ili BAM. Prikaži valutu, iznos, dobavljača i ključ.'),
  prompt(CalendarDays, 'Datumi posljednjih faktura', 'Grupiši 12 najnovijih ulaznih faktura po datumu dokumenta i prikaži broj faktura i ključeve za svaki datum.'),
  prompt(CalendarDays, 'Pregled ovog mjeseca', 'Za tekući kalendarski mjesec prikaži broj ulaznih dokumenata, ulazni PDV i iznos za plaćanje po tipu i valuti.'),
  prompt(CalendarDays, 'Pregled prošlog mjeseca', 'Za prethodni puni kalendarski mjesec napravi tabelu broja faktura, ulaznog PDV-a i iznosa za plaćanje po tipu i valuti.'),
  prompt(CalendarDays, 'Posljednjih sedam dana', 'Za posljednjih sedam kalendarskih dana, uključujući danas, prikaži broj dokumenata i iznose za plaćanje po tipu i valuti.'),
  prompt(CalendarDays, 'Posljednjih 30 dana', 'Izračunaj broj dokumenata, ulazni PDV i iznos za plaćanje u posljednjih 30 kalendarskih dana po tipu i valuti. Navedi tačne datume.'),
  prompt(BarChart3, 'Poređenje dva mjeseca', 'Uporedi posljednja dva završena kalendarska mjeseca po tipu dokumenta i valuti. Prikaži broj dokumenata, iznos za plaćanje i razliku.'),
  prompt(ShoppingBag, 'Mjesečni pregled nabavki', 'Prikaži broj dokumenata nabavke tipa 1000 i zbir za plaćanje po valutama za prethodni puni mjesec.'),
  prompt(ReceiptText, 'Mjesečni pregled troškova', 'Za prethodni puni mjesec izdvoji samo račune troškova tipa 1200. Prikaži broj, ulazni PDV i iznos za plaćanje po valuti.'),
  prompt(BarChart3, 'PDV u ovom kvartalu', 'Za tekući kalendarski kvartal do danas prikaži ulazni PDV po tipu dokumenta i valuti. Navedi period.'),
  prompt(BarChart3, 'Nabavke naspram troškova', 'Uporedi nabavke i račune troškova prošlog kalendarskog mjeseca po zajedničkoj valuti. Prikaži broj dokumenata i odnos iznosa za plaćanje tamo gdje se može izračunati.'),
  prompt(BarChart3, 'Prosječan iznos fakture', 'Izračunaj prosječan iznos za plaćanje po dokumentu za prethodni puni mjesec. Prikaži zasebno po valuti i tipu, uz broj dokumenata.'),
  prompt(ShoppingBag, 'Količine nabavljenih artikala', 'Saberi količine po šifri i jedinici mjere iz tri najnovije nabavke tipa 1000. Navedi Pantheon ključeve.'),
  prompt(ShoppingBag, 'Pet najvećih količina', 'U tri najnovije nabavke tipa 1000 pronađi do pet artikala s najvećom zbirnom količinom po jedinici mjere. Navedi šifre i ključeve dokumenata.'),
  prompt(Tags, 'Stavke posljednje nabavke', 'Otvori posljednju nabavku tipa 1000 i prikaži svaku dostupnu stavku sa šifrom, nazivom, količinom, jedinicom mjere, cijenom, rabatom i PDV-om. Navedi ključ.'),
  prompt(Tags, 'Stavke posljednjeg troška', 'Otvori posljednji račun troškova tipa 1200 i izvuci njegove dostupne stavke, količine, jedinične cijene i stope PDV-a. Navedi ključ.'),
  prompt(Tags, 'Stavke s rabatom', 'U dvije najnovije nabavke tipa 1000 pronađi stavke s rabatom većim od nule. Navedi šifru, naziv, rabat i ključ dokumenta.'),
  prompt(Tags, 'Stavke s najvećim rabatom', 'Izdvoji do tri stavke s najvećim pozitivnim rabatom u tri najnovije nabavke tipa 1000. Prikaži postotak, naziv, količinu i ključ dokumenta.'),
  prompt(Tags, 'Stope PDV-a na stavkama', 'U dvije najnovije nabavke tipa 1000 prikaži korištene PDV stope, broj dostupnih stavki po stopi i ključeve dokumenata.'),
  prompt(Tags, 'Razlike jediničnih cijena', 'Uporedi jedinične cijene artikala koji se javljaju u obje najnovije nabavke. Poredi samo istu šifru, valutu i jedinicu mjere. Navedi oba ključa.'),
  prompt(ShoppingBag, 'Artikli na više faktura', 'U tri najnovije nabavke pronađi šifre artikala koje se pojavljuju na najmanje dva dokumenta. Prikaži količinu po dokumentu i Pantheon ključeve.'),
  prompt(ClipboardList, 'Stavke bez šifre', 'Provjeri dvije najnovije nabavke tipa 1000. Za dostupne stavke bez šifre navedi naziv, količinu, redni broj i ključ dokumenta.'),
  prompt(ShoppingBag, 'Jedinice mjere u nabavci', 'Iz tri najnovije nabavke izvuci jedinice mjere, broj dostupnih stavki po jedinici i primjer artikla za svaku jedinicu.'),
  prompt(ClipboardList, 'Kratak pregled za računovodstvo', 'Pripremi tabelu za kontrolu posljednjih 5 ulaznih faktura. Prikaži datum, dobavljača, broj računa, tip, ulazni PDV, iznos, valutu i Pantheon ključ.'),
];

export function pickChatPrompts(previous: Prompt[] = []): Prompt[] {
  const pool = chatPrompts.filter((candidate) => !previous.includes(candidate));
  for (let index = 0; index < 4; index++) {
    const pick = index + Math.floor(Math.random() * (pool.length - index));
    [pool[index], pool[pick]] = [pool[pick], pool[index]];
  }
  return pool.slice(0, 4);
}
