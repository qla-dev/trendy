import { BarChart3, CalendarDays, ChartLine, Factory } from 'lucide-react';
import type { Prompt } from './chatPrompts';

const groups: Prompt[][] = [
  [
    { title: 'Status radnih naloga', icon: Factory, text: 'Prikaži radne naloge otvorene ovog mjeseca po trenutnom statusu. Koliko je zaključeno, a koliko je još u toku?' },
    { title: 'Nalozi u proizvodnji', icon: Factory, text: 'Prikaži posljednje evidentirane radne naloge ovog mjeseca u tabeli s proizvodom, kupcem, planiranom i proizvedenom količinom.' },
  ],
  [
    { title: 'Mjesečni trend proizvodnje', icon: ChartLine, text: 'Uporedi broj otvorenih radnih naloga po mjesecu u posljednjih šest završenih mjeseci. Prikaži grafikon i istakni najveću promjenu.' },
    { title: 'Kvartali u proizvodnji', icon: ChartLine, text: 'Uporedi broj radnih naloga u posljednja dva završena kvartala i prikaži njihove trenutne statuse.' },
  ],
  [
    { title: 'Narudžbe kupaca', icon: CalendarDays, text: 'Uporedi broj narudžbi kupaca u posljednja dva završena mjeseca. Prikaži apsolutnu i procentualnu promjenu.' },
    { title: 'Trend narudžbi kupaca', icon: CalendarDays, text: 'Prikaži mjesečni trend broja narudžbi kupaca za posljednjih šest završenih mjeseci. Koji mjesec ima najviše narudžbi?' },
  ],
  [
    { title: 'Najaktivniji kupci', icon: BarChart3, text: 'Koji kupci imaju najviše narudžbi u posljednjem završenom kvartalu? Prikaži prvih pet s brojem narudžbi.' },
    { title: 'Promjene među kupcima', icon: BarChart3, text: 'Uporedi pet kupaca s najviše narudžbi u posljednja dva završena kvartala. Ko se pojavio među prvih pet ili ispao iz grupe?' },
  ],
];

export const saraGreetings = [
  'Šta želiš provjeriti u Trendyju?',
  'Kako ti mogu pomoći danas?',
  'Šta te zanima u proizvodnji?',
  'Želiš li pregled narudžbi kupaca?',
  'Šta da potražim u Pantheonu?',
  'Odakle da počnemo?',
];

export function pickSaraPrompts(previous: Prompt[] = []): Prompt[] {
  return groups.map((prompts) => {
    const choices = prompts.filter((prompt) => !previous.includes(prompt));
    return choices[Math.floor(Math.random() * choices.length)];
  });
}
