# Pristup Akropola računaru (SSH preko Tailscalea)

Računar `desktop-e0esea6` drži Akropolu, kopiju Pantheona za analizu baze:

- `D:\akropola\ba_trendy_tsql`: T-SQL dump s procedurama, funkcijama, triggerima i view-ovima
- `D:\akropola-new`: Akropola aplikacija (backend i frontend)

Do njega se dolazi preko privatne Tailscale mreže i SSH-a. Nijedan port nije otvoren prema internetu.

## Za kolegu koji se povezuje

### 1. Uđi u Tailscale mrežu

1. Admin mreže ti pošalje pozivnicu na mail.
2. Prihvati pozivnicu i prijavi se svojim nalogom. Pristup radi tek kad te admin odobri.
3. Instaliraj Tailscale. U PowerShellu kao administrator:

   ```powershell
   winget install --id Tailscale.Tailscale -e
   ```

4. Prijavi se:

   ```powershell
   & "C:\Program Files\Tailscale\tailscale.exe" login
   ```

   Kad preglednik ponudi izbor mreže, izaberi **firminu mrežu**, ne svoju ličnu.
5. Provjeri da vidiš računar:

   ```powershell
   & "C:\Program Files\Tailscale\tailscale.exe" status
   ```

   U listi mora biti `desktop-e0esea6`. Ako ga nema, pokreni `tailscale switch --list` i provjeri da je zvjezdica kod firmine mreže.

### 2. Napravi svoj SSH ključ

```powershell
ssh-keygen -t ed25519 -f $env:USERPROFILE\.ssh\akropola -C "ime-prezime"
```

Adminu pošalji **samo** sadržaj fajla `akropola.pub`. Privatni ključ (fajl bez `.pub`) nikad ne šalji i ne dijeli. Svako ima svoj ključ.

### 3. Dodaj prečicu

U fajl `%USERPROFILE%\.ssh\config` dodaj:

```
Host akropola
    HostName desktop-e0esea6
    User pcs
    IdentityFile ~/.ssh/akropola
    IdentitiesOnly yes
    ServerAliveInterval 30
```

Ako ime `desktop-e0esea6` ne radi, u `HostName` upiši njegovu `100.x.x.x` adresu iz `tailscale status`.

### 4. Poveži se

```powershell
ssh akropola
```

Primjeri:

```powershell
ssh akropola "dir /b D:\akropola\ba_trendy_tsql\procedures"
```
```powershell
scp akropola:D:/akropola/ba_trendy_tsql/procedures/NEKA_PROCEDURA.sql .
```

Spoj na SQL Server na tom računaru, ako je pokrenut, ide kroz tunel bez otvaranja porta 1433:

```powershell
ssh -N -L 14330:localhost:1433 akropola
```

Zatim se spajaš na `127.0.0.1,14330`.

## Za admina

### Dodavanje kolege

1. U Tailscale admin konzoli, na tabu **Users**, klikni **Invite users**. Kad kolega prihvati pozivnicu, odobri ga sa **Approve**. Ulogu daj prema potrebi: **Member** se samo spaja, **Admin** upravlja mrežom.
2. Na `desktop-e0esea6`, u PowerShellu kao administrator, dodaj njegov javni ključ kao novi red:

   ```powershell
   Add-Content -Path C:\ProgramData\ssh\administrators_authorized_keys -Value 'ssh-ed25519 AAAA... ime-prezime' -Encoding ascii
   ```

   Koristi `Add-Content -Encoding ascii`, ne `echo >>`. PowerShell 5.1 inače zapiše UTF-16, a SSH taj fajl ne prihvata.

### Uklanjanje kolege

1. Iz `C:\ProgramData\ssh\administrators_authorized_keys` obriši red s njegovim imenom.
2. U Tailscale admin konzoli ukloni korisnika ili njegov uređaj.

### Kako je server podešen

- OpenSSH Server je instaliran, a servis `sshd` se pokreće automatski.
- Prijava lozinkom je isključena (`PasswordAuthentication no` u `C:\ProgramData\ssh\sshd_config`), dozvoljeni su samo ključevi.
- Fajl `administrators_authorized_keys` mogu čitati samo Administrators i SYSTEM:

  ```powershell
  icacls C:\ProgramData\ssh\administrators_authorized_keys /inheritance:r /grant '*S-1-5-32-544:F' /grant '*S-1-5-18:F'
  ```

## Pravila

- Korisnik `pcs` je administrator na tom računaru. Ništa ne mijenjaj i ne briši bez dogovora.
- Taj računar može imati pristup produkcijskoj bazi `BA_TRENDY`, koja je **samo za čitanje**. Testna knjiženja idu samo na `BA_TRENDY_TESTNA`.
- SSH (22) i SQL Server (1433) ne otvarati na javnoj IP adresi. Pristup ide isključivo kroz Tailscale.
