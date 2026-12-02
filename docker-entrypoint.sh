set -e

: "${SMTP_HOST:=smtp.gmail.com}"
: "${SMTP_PORT:=587}"
: "${SMTP_USER:=}"
: "${SMTP_PASS:=}"
: "${SMTP_SECURITY:=STARTTLS}"
: "${MAIL_FROM:=${SMTP_USER}}"
: "${TZ:=Asia/Kuala_Lumpur}"

if [ -z "$SMTP_USER" ] || [ -z "$SMTP_PASS" ]; then
    echo "WARNING: SMTP_USER / SMTP_PASS are not set." >&2
    echo "         mail() will fail to deliver (this is normal for a local dev run)." >&2
    cat > /etc/msmtprc <<EOF
defaults
auth           off
logfile        /dev/stdout
account        default
host           localhost
port           25
from           no-reply@localhost
EOF
else
    sed -e "s|__SMTP_HOST__|${SMTP_HOST}|g" \
        -e "s|__SMTP_PORT__|${SMTP_PORT}|g" \
        -e "s|__SMTP_USER__|${SMTP_USER}|g" \
        -e "s|__SMTP_PASS__|${SMTP_PASS}|g" \
        -e "s|__MAIL_FROM__|${MAIL_FROM}|g" \
        /app/msmtprc.template > /etc/msmtprc
    chown root:www-data /etc/msmtprc
    chmod 640 /etc/msmtprc
    echo "msmtp configured -> ${SMTP_HOST}:${SMTP_PORT} as ${SMTP_USER}"
fi

echo "sendmail_path = /usr/bin/msmtp -t -i" > /usr/local/etc/php/conf.d/mail.ini

echo "date.timezone = ${TZ}" > /usr/local/etc/php/conf.d/timezone.ini

shell_quote() {
    printf "'%s'" "$(printf '%s' "$1" | sed "s/'/'\\\\''/g")"
}

ENV_FILE=/etc/default/esign-reminder.env
: > "$ENV_FILE"
chmod 600 "$ENV_FILE"

for var in ESIGN_REMINDER_TOKEN \
           DB_HOST DB_NAME DB_USER DB_PASS \
           SMTP_HOST SMTP_PORT SMTP_USER SMTP_PASS SMTP_SECURITY \
           MAIL_FROM APP_BASE_URL TZ; do
    if [ -n "${!var+x}" ]; then

        printf 'export %s=%s\n' "$var" "$(shell_quote "${!var}")" >> "$ENV_FILE"
    fi
done

if [ -z "${ESIGN_REMINDER_TOKEN:-}" ]; then
    echo "WARNING: ESIGN_REMINDER_TOKEN is not set." >&2
    echo "         esign_reminder.php will refuse to run, and the reason is" >&2
    echo "         written to /var/log/esign_reminder.log every minute. Set it" >&2
    echo "         with: docker run -e ESIGN_REMINDER_TOKEN=... or in .env" >&2
fi

touch /var/log/esign_reminder.log
chmod 644 /var/log/esign_reminder.log

touch /var/log/maintenance.log
chmod 644 /var/log/maintenance.log

if ! cron; then
    echo "WARNING: cron failed to start; the eSign reminder will NOT run." >&2
fi

exec "$@"