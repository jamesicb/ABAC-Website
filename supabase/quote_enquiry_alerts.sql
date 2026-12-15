-- Email alerts for new quote enquiries.
-- Every time a row is added to quote_enquiries, Supabase emails its details
-- to everyone in quote_alert_recipients, through Brevo (brevo.com, free up to
-- 300 emails a day). Paste this whole file into Supabase > SQL Editor > New
-- query, and press Run. It is safe to run again.
--
-- Before it can send, store your Brevo API key once (Brevo > SMTP & API >
-- API keys > Generate). In SQL Editor run, with your key in place of the dots:
--
--   select vault.create_secret('xkeysib-...', 'brevo_api_key');
--
-- To change the key later:
--
--   select vault.update_secret(id, 'xkeysib-...')
--   from vault.secrets where name = 'brevo_api_key';
--
-- The sender (alert_sender below) must be a sender address verified in
-- Brevo > Senders, Domains & Dedicated IPs > Senders. To switch it later
-- (for example to fiona.abac@gmail.com once that is verified in Brevo):
--
--   update public.quote_alert_settings set sender_email = 'fiona.abac@gmail.com';
--
-- Who gets the alerts: Table Editor > quote_alert_recipients. Add a row to
-- add someone, delete their row to stop. Nobody outside the dashboard can
-- see or change this list, and the addresses never appear on the website.
--
-- If an email can't be sent, the enquiry is still saved. Sending results are
-- in the net._http_response table for a few hours (status 201 = sent).

create extension if not exists pg_net;

-- Who gets the alerts
create table if not exists public.quote_alert_recipients (
  email      text primary key check (email ~* '^[^@\s]+@[^@\s]+\.[^@\s]+$'),
  name       text,
  added_at   timestamptz not null default now()
);
comment on table public.quote_alert_recipients is 'Who is emailed when a new quote enquiry comes in. Add a row to add someone, delete it to stop.';
alter table public.quote_alert_recipients enable row level security;
revoke all on table public.quote_alert_recipients from anon, authenticated;

insert into public.quote_alert_recipients (email, name) values
  ('fiona.abac@gmail.com', 'Fiona'),
  ('jameswhelanicb32@gmail.com', 'James')
on conflict (email) do nothing;

-- Settings (one row): the address the alerts come from
create table if not exists public.quote_alert_settings (
  id            boolean primary key default true check (id),
  sender_email  text not null,
  sender_name   text not null default 'Absolute Acrylics website'
);
alter table public.quote_alert_settings enable row level security;
revoke all on table public.quote_alert_settings from anon, authenticated;
insert into public.quote_alert_settings (sender_email) values ('jameswhelanicb32@gmail.com')
on conflict (id) do nothing;

create or replace function public.notify_quote_enquiry()
returns trigger
language plpgsql
security definer
set search_path = ''
as $$
declare
  api_key   text;
  sender    record;
  recips    jsonb;
  esc       text[];
  when_txt  text;
  phone_tel text;
  subject   text;
  html      text;
  payload   jsonb;
begin
  select decrypted_secret into api_key
    from vault.decrypted_secrets where name = 'brevo_api_key' limit 1;
  select jsonb_agg(jsonb_build_object('email', email) order by email) into recips
    from public.quote_alert_recipients;
  select sender_email, sender_name into sender from public.quote_alert_settings limit 1;

  if api_key is null or recips is null or sender.sender_email is null then
    raise warning 'quote alert not sent: Brevo key, recipients or sender missing';
    return new;
  end if;

  -- Escape what the visitor typed before it goes into the email
  select array_agg(
           replace(replace(replace(replace(coalesce(v, ''), '&', '&amp;'), '<', '&lt;'), '>', '&gt;'), '"', '&quot;')
           order by i)
    into esc
    from unnest(array[new.name, new.phone, new.email, new.address, new.message, new.form])
         with ordinality as t(v, i);

  when_txt  := to_char(new.created_at at time zone 'Europe/Dublin', 'FMDay FMDD FMMonth YYYY, HH24:MI');
  phone_tel := regexp_replace(coalesce(new.phone, ''), '[^0-9+]', '', 'g');
  subject   := left('New quote enquiry: ' || new.name || ', ' || new.address, 120);

  html := '<div style="font-family:Arial,sans-serif;font-size:15px;color:#1b2a3a;line-height:1.5">'
       || '<h2 style="margin:0 0 12px;font-size:19px">New quote enquiry</h2>'
       || '<table cellpadding="6" style="border-collapse:collapse">'
       || '<tr><td style="color:#667"><b>Name</b></td><td>' || esc[1] || '</td></tr>'
       || '<tr><td style="color:#667"><b>Phone</b></td><td><a href="tel:' || phone_tel || '">' || esc[2] || '</a></td></tr>'
       || case when new.email is not null and new.email <> '' then
            '<tr><td style="color:#667"><b>Email</b></td><td><a href="mailto:' || esc[3] || '">' || esc[3] || '</a></td></tr>'
          else '' end
       || '<tr><td style="color:#667"><b>Address</b></td><td>' || esc[4] || '</td></tr>'
       || case when new.message is not null and new.message <> '' then
            '<tr><td style="color:#667;vertical-align:top"><b>Message</b></td><td style="white-space:pre-wrap">' || esc[5] || '</td></tr>'
          else '' end
       || '<tr><td style="color:#667"><b>Received</b></td><td>' || when_txt || '</td></tr>'
       || case when new.form is not null and new.form <> '' then
            '<tr><td style="color:#667"><b>Form</b></td><td>' || esc[6] || '</td></tr>'
          else '' end
       || '</table>'
       || '<p style="color:#667;font-size:13px;margin-top:16px">Saved in Supabase &gt; Table Editor &gt; quote_enquiries (#' || new.id || ').</p>'
       || '</div>';

  payload := jsonb_build_object(
    'sender', jsonb_build_object('email', sender.sender_email, 'name', sender.sender_name),
    'to', recips,
    'subject', subject,
    'htmlContent', html
  );
  if new.email is not null and new.email <> '' then
    payload := payload || jsonb_build_object('replyTo', jsonb_build_object('email', new.email, 'name', new.name));
  end if;

  -- Queued and sent in the background: the website never waits for it
  perform net.http_post(
    url     := 'https://api.brevo.com/v3/smtp/email',
    body    := payload,
    headers := jsonb_build_object('api-key', api_key, 'Content-Type', 'application/json', 'Accept', 'application/json')
  );
  return new;
exception when others then
  -- Never lose an enquiry because the alert failed
  raise warning 'quote alert not sent: %', sqlerrm;
  return new;
end;
$$;

revoke all on function public.notify_quote_enquiry() from public, anon, authenticated;

drop trigger if exists quote_enquiry_alert on public.quote_enquiries;
create trigger quote_enquiry_alert
  after insert on public.quote_enquiries
  for each row execute function public.notify_quote_enquiry();
