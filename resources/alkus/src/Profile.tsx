import { useEffect, useState } from 'react';
import { Database } from 'lucide-react';
import { api, ApiError } from './api';
import { ChatChartFigure } from './ChatCharts';
import { formatDate, formatNumber, shortMonthNames } from './format';
import './profile.css';

type Usage = {
  today: string; lifetimeTokens: number; peakDailyTokens: number; longestScanSeconds: number | null;
  longestStreak: number; currentStreak: number; activity: Record<string, number>;
};
type ProfileData = { name: string; username: string | null; usage: Usage };
type Connection = {
  host: string; port: string | number; database: string; username: string; driver: string;
  encrypt: boolean; trustServerCertificate: boolean; loginTimeout: number; connected: boolean;
};
const modes = [['daily', 'Dnevno'], ['weekly', 'Sedmično'], ['cumulative', 'Kumulativno']] as const;
const dayMs = 86400000;
const dayLabel = (days: number) => `${formatNumber(days, 0)} ${days === 1 ? 'dan' : 'dana'}`;

function duration(seconds: number | null) {
  if (seconds === null) return '—';
  if (seconds < 60) return `${seconds} s`;
  const hours = Math.floor(seconds / 3600);
  return [hours ? `${hours} h` : '', `${Math.floor(seconds % 3600 / 60)} min`].filter(Boolean).join(' ');
}

function TokenActivity({ usage }: { usage: Usage }) {
  const [mode, setMode] = useState<(typeof modes)[number][0]>('daily');
  const year = Number(usage.today.slice(0, 4));
  const start = Date.UTC(year, 0, 1);
  const days = Array.from({ length: (Date.UTC(year + 1, 0, 1) - start) / dayMs }, (_, index) => {
    const date = new Date(start + index * dayMs);
    const key = date.toISOString().slice(0, 10);
    return { date, key, tokens: usage.activity[key] ?? 0 };
  });
  const offset = (new Date(start).getUTCDay() + 6) % 7;
  const activeDays = days.filter(({ tokens }) => tokens > 0);
  const peak = Math.max(1, ...activeDays.map(({ tokens }) => tokens));
  const weeks = new Map<string, number>();
  days.forEach(({ key, tokens }, index) => {
    if (key > usage.today) return;
    const week = days[Math.max(0, index - (index + offset) % 7)].key;
    weeks.set(week, (weeks.get(week) ?? 0) + tokens);
  });
  let runningTotal = 0;
  const cumulative = [...weeks.values()].map((tokens) => runningTotal += tokens);

  return <section className="panel profile-activity" aria-labelledby="profile-activity-title">
    <div className="profile-section-heading">
      <div><h2 id="profile-activity-title">Aktivnost tokena</h2><p className="muted">{year}</p></div>
      <div className="profile-period" role="group" aria-label="Prikaz aktivnosti">
        {modes.map(([value, label]) => <button type="button" className="button secondary" key={value}
          aria-pressed={mode === value} onClick={() => setMode(value)}>{label}</button>)}
      </div>
    </div>
    {mode === 'daily' ? <>
      <div className="profile-calendar-scroll" tabIndex={0} role="region" aria-label="Kalendar potrošnje tokena">
        <div className="profile-calendar" aria-hidden="true">
          {days.map(({ date, key }, index) => date.getUTCDate() === 1 && <span key={key} className="profile-month"
            style={{ gridColumn: Math.floor((index + offset) / 7) + 2, gridRow: 1 }}>{shortMonthNames[date.getUTCMonth()]}</span>)}
          {days.map(({ key, tokens }, index) => {
            const column = Math.floor((index + offset) / 7) + 2;
            const level = tokens ? Math.ceil(tokens / peak * 4) : 0;
            return <span key={key} className="profile-calendar-cell" data-level={level}
              data-future={key > usage.today ? '' : undefined} data-today={key === usage.today ? '' : undefined}
              style={{ gridColumn: column, gridRow: (index + offset) % 7 + 2 }}
              title={key <= usage.today ? `${formatDate(key)} · ${formatNumber(tokens, 0)} tokena` : undefined} />;
          })}
          {[[2, 'Pon'], [4, 'Sri'], [6, 'Pet']].map(([row, label]) => <span key={row} className="profile-weekday"
            style={{ gridColumn: 1, gridRow: row }}>{label}</span>)}
        </div>
      </div>
      {activeDays.length ? <details className="profile-daily-data">
        <summary>Dnevni podaci</summary>
        <dl>{activeDays.map(({ key, tokens }) => <div key={key}>
          <dt>{formatDate(key)}</dt><dd>{formatNumber(tokens, 0)} tokena</dd>
        </div>)}</dl>
      </details> : <p className="muted">Ove godine još nema potrošnje tokena.</p>}
    </> : <ChatChartFigure chart={{
      title: mode === 'weekly' ? 'Sedmična potrošnja' : 'Ukupna potrošnja kroz godinu',
      type: mode === 'weekly' ? 'bar' : 'area', unit: 'tokena', labels: [...weeks.keys()],
      series: [{ name: 'Tokeni', values: mode === 'weekly' ? [...weeks.values()] : cumulative }],
    }} />}
  </section>;
}

export default function Profile({ name, onSessionExpired }: { name: string; onSessionExpired: () => void }) {
  const [profile, setProfile] = useState<ProfileData>();
  const [profileError, setProfileError] = useState(false);
  const [connection, setConnection] = useState<Connection | null>();

  useEffect(() => {
    const controller = new AbortController();
    const options = { signal: controller.signal };
    function handleError(error: unknown, unavailable: () => void) {
      if (controller.signal.aborted) return;
      if (error instanceof ApiError && error.status === 401) onSessionExpired();
      else unavailable();
    }
    api<ProfileData>('profile', options).then(setProfile)
      .catch((error) => handleError(error, () => setProfileError(true)));
    api<{ connection: Connection | null }>('profile/database', options).then((data) => setConnection(data.connection))
      .catch((error) => handleError(error, () => setConnection(null)));
    return () => controller.abort();
  }, [onSessionExpired]);

  const displayName = profile?.name || name || profile?.username || 'Profil';
  const initials = displayName.trim().split(/\s+/).slice(0, 2).map((part) => Array.from(part)[0]).join('').toLocaleUpperCase('bs');
  const usage = profile?.usage;

  return <div className="workspace-page profile-page">
    <header className="panel profile-overview">
      <span className="profile-avatar" aria-hidden="true">{initials}</span>
      <div><h1>{displayName}</h1>{profile?.username && <p className="muted">@{profile.username}</p>}</div>
    </header>
    {usage ? <>
      <dl className="profile-metrics" aria-label="Statistika korištenja">
        {[
          ['Ukupno tokena', formatNumber(usage.lifetimeTokens, 0)],
          ['Najviše tokena u danu', formatNumber(usage.peakDailyTokens, 0)],
          ['Najduže skeniranje', duration(usage.longestScanSeconds)],
          ['Najduži niz', dayLabel(usage.longestStreak)],
          ['Trenutni niz', dayLabel(usage.currentStreak)],
        ].map(([label, value]) => <div className="panel profile-metric" key={label}><dt>{label}</dt><dd>{value}</dd></div>)}
      </dl>
      <TokenActivity usage={usage} />
    </> : <p className={profileError ? 'notice' : 'muted'} role={profileError ? 'alert' : 'status'}>
      {profileError ? 'Statistika trenutno nije dostupna.' : 'Učitavanje statistike…'}
    </p>}
    <section className="panel profile-database" aria-labelledby="profile-database-title">
      <div className="profile-section-heading">
        <h2 id="profile-database-title"><Database size={19} aria-hidden="true" /> Veza s Pantheon bazom</h2>
        {connection && <span className={`status${connection.connected ? ' success' : ''}`}>
          {connection.connected ? 'Povezano' : 'Veza nije dostupna'}
        </span>}
      </div>
      {connection ? <dl className="profile-connection-values">
        {[
          ['Host', connection.host], ['Port', connection.port], ['Baza podataka', connection.database],
          ['Korisnik baze', connection.username], ['Tip veze', connection.driver === 'sqlsrv' ? 'SQL Server' : connection.driver],
          ['Šifriranje veze', connection.encrypt ? 'Uključeno' : 'Isključeno'],
          ['Pouzdanost certifikata servera', connection.trustServerCertificate ? 'Vjeruj certifikatu' : 'Provjeri certifikat'],
          ['Vremensko ograničenje prijave', `${connection.loginTimeout} s`],
        ].map(([label, value]) => <div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}
      </dl> : <p className="muted" role="status">{connection === null ? 'Podaci o vezi trenutno nisu dostupni.' : 'Provjera veze…'}</p>}
    </section>
  </div>;
}
