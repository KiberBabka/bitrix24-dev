#!/usr/bin/env bash
# Изолированный тест. Нужны обычные php, git, rsync и GNU-утилиты.
set -euo pipefail
(( EUID != 0 )) || { echo 'Запусти тест без sudo' >&2; exit 1; }
for cmd in php git rsync; do
    command -v "$cmd" >/dev/null || { echo "Не установлен $cmd" >&2; exit 1; }
done
script=$(realpath "$(dirname "${BASH_SOURCE[0]}")/../bin/deploy-local.sh")
box=$(mktemp -d "${TMPDIR:-/tmp}/bx-test.XXXXXXXX")
trap 'rm -rf -- "${box:?}"' EXIT
export HOME="$box/home" TMPDIR="$box/tmp" BX_SITE_ROOT="$box/test site"
export GIT_CONFIG_NOSYSTEM=1
unset GIT_DIR GIT_INDEX_FILE GIT_WORK_TREE
dest="$BX_SITE_ROOT/local"
mkdir -p "$HOME" "$TMPDIR" "$box/mock" "$dest" "$BX_SITE_ROOT/bitrix/modules/main/include"
touch "$BX_SITE_ROOT/bitrix/modules/main/include/prolog_before.php"

# Стенд запускает получателя с правами текущего пользователя, без обращения к sudo.
cat > "$box/mock/sudo" <<'STUB'
#!/usr/bin/env bash
set -eu
[[ $1 == -H && $2 == -u && $3 == bitrix && $4 == -- ]] || exit 1
shift 4
[[ $1 == bash ]] || exit 1
exec "$@"
STUB
chmod 0755 "$box/mock/sudo"
export PATH="$box/mock:$PATH"
[[ $(command -v sudo) == "$box/mock/sudo" ]] || exit 1
git init -q "$box/my project"
cd "$box/my project"
mkdir -p bin local/dev-check local/.idea
install -m 0755 "$script" bin/deploy-local.sh
entry=bin/deploy-local.sh
touch local/.gitkeep local/dev-check/index.php local/.idea/misc.xml local/.env
git add -f -- local/
echo 'keep' > "$dest/other.txt"
"$entry"
[[ ! -e $dest/.gitkeep && ! -e $dest/dev-check && ! -e $dest/.idea && ! -e $dest/.env ]]
echo 'OK 1. Служебные файлы исключены'

file='module test/hello.php'
mkdir 'local/module test'
echo '<?php echo 1;' > "local/$file"
echo 'untracked' > local/private.txt
git add -N -- "local/$file"
"$entry" --dry-run
[[ ! -e "$dest/module test" ]]
echo 'OK 2. Предпросмотр без записи на сайт'
"$entry"
cmp "local/$file" "$dest/$file"
[[ ! -e $dest/private.txt && ! -e $dest/dev-check && ! -e $dest/.env && ! -e $dest/.gitkeep ]]
echo 'OK 3. Создание, пробел в имени, фильтрация'
echo '<?php echo 2;' > "local/$file"
"$entry"
cmp "local/$file" "$dest/$file"
inode=$(stat -c '%i' "$dest/$file")
"$entry"
[[ $inode == "$(stat -c '%i' "$dest/$file")" ]]
echo 'OK 4. Обновление и повторный запуск'

echo '<?php echo 3;' > "local/$file"
echo '<?php echo ;' > local/bad.php
git add -N -- local/bad.php
if "$entry"; then echo 'Не обнаружена ошибка PHP' >&2; exit 1; fi
[[ ! -e $dest/bad.php && $(cat "$dest/$file") == '<?php echo 2;' ]]
rm local/bad.php
echo 'OK 5. Ошибка синтаксиса остановила всю передачу'
rm "local/$file"
"$entry"
[[ -f $dest/$file && $(cat "$dest/other.txt") == keep ]]
echo 'OK 6. Удалённые локально и посторонние файлы на месте'

ln -s "$dest/other.txt" "local/$file"
if "$entry"; then echo 'Пропущена ссылка источника' >&2; exit 1; fi
rm "local/$file"
echo '<?php echo 4;' > "local/$file"
mv "$dest/module test" "$box/outside"
ln -s "$box/outside" "$dest/module test"
if "$entry"; then echo 'Пропущена ссылка назначения' >&2; exit 1; fi
[[ $(cat "$box/outside/hello.php") == '<?php echo 2;' ]]
echo 'OK 7. Защита от ссылок'
if "$entry" --delete; then exit 1; fi
[[ -z $(ls -A "$TMPDIR") && -z $(find "$HOME" -name '.bx-stage.*' -print -quit) ]]
echo 'OK 8. Неизвестный параметр отклонён, временные каталоги очищены'
