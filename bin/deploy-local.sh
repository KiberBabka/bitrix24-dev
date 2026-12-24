#!/usr/bin/env bash
# Локальная ВМ BitrixEnv. !Запуск только от своего имени!
set -euo pipefail

fail() { printf 'Ошибка: %s\n' "$*" >&2; exit 1; }

mode=apply
case "${1:-}" in
    --dry-run) mode=preview; shift ;;
    -h|--help) echo 'BX_SITE_ROOT=/путь/к/порталу ./bin/deploy-local.sh [--dry-run]'; exit 0 ;;
esac
(( $# == 0 )) || fail 'Допустим только параметр --dry-run'
(( EUID != 0 )) || fail 'Запускай скрипт от пользователя разработчика'
site=${BX_SITE_ROOT:-}
[[ $site == /* && $site != / ]] || fail 'Укажи абсолютный путь BX_SITE_ROOT к учебному порталу'
for tool in git php tar sudo install realpath mktemp; do
    command -v "$tool" >/dev/null || fail "Не найдена команда $tool"
done

root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)
cd -- "$root"
[[ $(git rev-parse --show-toplevel) == "$root" ]] || fail 'Нужен корень Git-репозитория'
[[ -d local && ! -L local ]] || fail 'Нужен обычный каталог local/'
[[ -z $(git ls-files -u -- local/) ]] || fail 'В local/ есть конфликты Git'

# Снимок рабочей версии. До успешного php -l портал не затрагиваем.
tmp=$(mktemp -d "${TMPDIR:-/tmp}/bx-local.XXXXXXXX")
trap 'rm -rf -- "${tmp:?}"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
mkdir "$tmp/tree"
git ls-files --cached -z -- local/ > "$tmp/list"
git ls-files --others --exclude-standard -- local/ > "$tmp/new"
if [[ -s $tmp/new ]]; then
    echo 'Новые файлы пропущены. Для нужных выполни git add -N -- путь' >&2
    cat "$tmp/new" >&2
fi

count=0
while IFS= read -r -d '' file; do
    rel=${file#local/}
    # Временные, скрытые, служебные файлы и ключи не публикуются
    case "/${rel,,}" in
        /dev-check/*|*/.*|*/node_modules/*|*.iml|*.pem|*.key|*.sql|*.sql.gz|*.dump|*.log|*.swp|*.tmp|*~) continue ;;
    esac
    [[ ! -L $file ]] || fail "Ссылка в источнике: $file"
    [[ -e $file ]] || continue  # Удаление в проекте ничего не удаляет на сайте
    [[ -f $file && $(realpath -e -- "$file") == "$root/$file" ]] || fail "Проверь путь $file"
    copy="$tmp/tree/$rel"
    install -D -m 0644 -- "$file" "$copy"
    case "${rel,,}" in
        *.php|*.phtml|*.php[0-9]|*.inc)
            if ! lint=$(php -l "$copy" 2>&1); then
                printf '%s\n' "$lint" >&2
                fail "Синтаксис PHP: $file"
            fi
            ;;
    esac
    (( ++count ))
done < "$tmp/list"

if (( count == 0 )); then
    echo 'Нет файлов для выкладки. Портал не затронут.'
    exit 0
fi
printf 'Файлов в снимке: %d. Назначение: %s/local/\n' "$count" "$site"

# Передаём снимок через канал. Пользователю bitrix не нужен доступ к проекту.
receiver=$(cat <<'RECEIVER'
set -euo pipefail
umask 022
site=$1
dest="$site/local"
[[ $(realpath -e -- "$site") == "$site" && -f $site/bitrix/modules/main/include/prolog_before.php ]] ||
    { echo "Проверь путь к порталу и отсутствие ссылок в нём" >&2; exit 1; }
[[ -d $dest && ! -L $dest && -w $dest ]] ||
    { echo "Нужен доступный для записи каталог $dest без симлинка" >&2; exit 1; }
stage=$(mktemp -d "$HOME/.bx-stage.XXXXXXXX")
trap 'rm -rf -- "${stage:?}"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
mkdir "$stage/tree"
tar --extract --file=- --directory="$stage/tree" --no-same-owner
cd "$stage/tree"
find . -mindepth 1 -print0 > "$stage/paths"
while IFS= read -r -d '' entry; do
    target="$dest/${entry#./}"
    if [[ -L $target ]] ||
        [[ -e $target && -d $entry && ! -d $target ]] ||
        [[ -e $target && -f $entry && ! -f $target ]]; then
        printf 'Конфликт путей: %s\n' "$target" >&2
        exit 1
    fi
done < "$stage/paths"

options=(--recursive --checksum --itemize-changes --chmod=D755,F644)
if [[ $2 == preview ]]; then
    options+=(--dry-run)
    echo "Предпросмотр. Файлы портала останутся без изменений."
fi
rsync "${options[@]}" -- ./ "$dest/"
RECEIVER
)

tar -C "$tmp/tree" -cf - . | sudo -H -u bitrix -- bash -c "$receiver" deploy "$site" "$mode"
echo 'Готово.'
