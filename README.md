# Filament Quick Login

**Русский** · [English](README.en.md)

Войдите в Filament под тестовым пользователем в один клик и переключайтесь между аккаунтами в шапке панели. Так можно проверить одну страницу с разными ролями или от имени сотрудников разных компаний.

> [!WARNING]
> **Только для изолированной локальной разработки. Отключайте быстрый вход на продакшене и общих стендах.**
> Любой, кто откроет страницу входа с активным плагином, увидит список аккаунтов и сможет войти под доступным пользователем **без пароля**, в том числе под администратором.
>
> - Устанавливайте пакет через `require-dev`. На продакшене задайте `APP_ENV=production`, выполните `composer install --no-dev` и собирайте кеши конфигурации и маршрутов в целевом окружении.
> - Регистрируйте плагин только в `local`, как в примере ниже. Не открывайте локальную панель в интернет через туннель. Используйте отдельную тестовую базу и вымышленные аккаунты.
> - После деплоя проверьте, что на странице входа нет списка сотрудников, а `php artisan route:list --path=quick-login` не показывает маршрут плагина.

## Как выглядит

| Обычная панель | Несколько организаций (multi-tenant) |
| --- | --- |
| ![Вход по паролю и единый список тестовых пользователей](docs/screenshots/simple.png) | ![Пользователи на странице входа сгруппированы по Northwind и Contoso](docs/screenshots/grouped.png) |
| ![Смена пользователя из шапки с отметкой текущего аккаунта](docs/screenshots/simple-menu.png) | ![Выбор сотрудника другой компании из шапки панели](docs/screenshots/grouped-menu.png) |

На широком экране список виден рядом с формой входа, на телефоне откройте вкладку **Быстрый вход**. Из пустого поля почты нажмите **↓** для выбора первого доступного аккаунта или **↑** для последнего. Дальше перемещайтесь стрелками и нажмите **Enter** для входа. **Esc** закрывает меню в шапке.

В шапке видны имя, организация и роли активного пользователя. При смене пользователя панель сбрасывает отметку о подтверждении пароля и заново открывает текущий адрес с параметрами URL, включая фильтры. Несохранённые данные формы теряются. Если новому пользователю страница недоступна, приложение может вернуть 403 или 404.

## Установка

Требуются PHP 8.3+, Laravel 13 и Filament 5. После регистрации пакета на Packagist выполните в каталоге приложения

```bash
composer require --dev 'apimediaru/filament-quick-login:^0.1.1'
```

Для установки ветки разработки напрямую с GitHub используйте следующие команды. Пока репозиторий приватный, понадобится доступ к нему.

```bash
composer config repositories.quick-login git https://github.com/apimediaru/filament-quick-login.git
composer require --dev 'apimediaru/filament-quick-login:dev-main'
```

> [!NOTE]
> При установке с нуля Composer может заблокировать OpenSpout 4, который требует Filament 5.12.7. [Предупреждение GHSA-84qc-g7hh-cwgg](https://github.com/openspout/openspout/security/advisories/GHSA-84qc-g7hh-cwgg) касается чтения ODS и XLSX. Quick Login не читает таблицы. Проверьте зависимости приложения и доступные обновления Filament. Исключение из тестового окружения пакета не распространяется на приложение.

## Настройка обычной панели

В методе `panel()` провайдера нужной панели оставьте стандартную форму входа и добавьте регистрацию плагина. Проверка `class_exists()` позволяет загрузить панель после установки без dev-зависимостей.

```php
use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;

// Настройте обычную форму входа и middleware панели.
$panel->login();

if ($this->app->environment('local') && class_exists(QuickLoginPlugin::class)) {
    $panel->plugin(
        QuickLoginPlugin::make()->users(['alex@example.test', 'anna@example.test']),
    );
}

return $panel;
```

Пакет использует сессионный guard панели с Eloquent-провайдером и полем `email` в модели пользователя. Приложение само создаёт пользователей, назначает роли и связывает сотрудников с компаниями. Публиковать конфигурацию пакета и выполнять его миграции не требуется.

| Метод | Что передать | Когда использовать |
| --- | --- | --- |
| `users()` | Список email или функцию, которая его возвращает | Всегда. Пустой список скрывает компонент |
| `roles()` | Класс enum для Spatie или функцию от пользователя | Чтобы показать подписи ролей |
| `tenant()` | Функцию от пользователя, возвращающую организацию или `null` | Чтобы сгруппировать аккаунты по компаниям |

Для общего списка с сидером можно передать `->users(fn (): array => config('dev.quick_login_emails', []))`. Верните из настройки массив адресов. Если записи ещё нет, строка подскажет запустить сидер приложения. Дублирующиеся записи в БД и отказ `FilamentUser::canAccessPanel()` блокируют вход.

В примерах ниже заменяйте выражение `QuickLoginPlugin::make()…` внутри той же проверки окружения. Импорты `use` добавляйте в начале файла.

## Подписи ролей

Если модель пользователя использует `Spatie\Permission\Traits\HasRoles` из Laravel Permission 7 или 8, передайте enum приложения.

```php
use App\Enums\UserRole;

QuickLoginPlugin::make()
    ->users(['alex@example.test', 'anna@example.test'])
    ->roles(UserRole::class);
```

Для фактических имён ролей используются значения backed enum или имена вариантов обычного enum. Если вариант реализует `Filament\Support\Contracts\HasLabel`, применяется его подпись. Для неизвестных ролей и вариантов без подписи выводится исходное имя.

Для своего источника ролей передайте функцию, которая получает пользователя и возвращает строку, вариант enum или массив таких значений. В этом примере приложение преобразует поле ролей в массив.

```php
use App\Models\User;

QuickLoginPlugin::make()
    ->users(['alex@example.test', 'anna@example.test'])
    ->roles(fn (User $user): array => $user->role_names ?? []);
```

Вызов `roles()` необязателен. Подписи отображаются в списках входа и переключения, а роли текущего пользователя видны на кнопке в шапке. Доступные аккаунты по-прежнему определяет `users()`.

## Панель с несколькими организациями

Добавьте `tenant()`, если приложение определяет организацию каждого аккаунта. В примере метод `currentOrganization()` предоставляет приложение, а `UserRole` задаёт подписи ролей Spatie.

```php
use App\Enums\UserRole;
use App\Models\User;

QuickLoginPlugin::make()
    ->users(['alex@example.test', 'anna@example.test', 'eva@example.test', 'hugo@example.test'])
    ->roles(UserRole::class)
    ->tenant(fn (User $user) => $user->currentOrganization());
```

Функция возвращает объект организации с ключом `getKey()` (целое число или строка) и отображаемым именем. Подходит модель Eloquent. Если единственной организации нет, верните `null`. В этом случае быстрый вход для аккаунта недоступен. Пакет группирует по ключу, повторно определяет организацию перед входом и отклоняет устаревший выбор с HTTP 403, сохраняя сессию.

**Границы поддержки multi-tenancy.** Вы меняете компанию через выбор другого пользователя. Переключение активной организации одного пользователя и изоляцию данных реализует само приложение. Группировка работает без нативного tenancy Filament. Если роли не нужны, уберите `roles()` и импорт `UserRole`.

## Имена пользователей и организаций

По умолчанию достаточно атрибута `name`. Если модель реализует `Filament\Models\Contracts\HasName`, приоритет получает `getFilamentName()`. Каждая модель сама выбирает поля для отображения. Настройки плагина остаются прежними.

```php
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable implements HasName
{
    public function getFilamentName(): string
    {
        return trim($this->first_name.' '.$this->last_name) ?: $this->email;
    }
}

class Organization extends Model implements HasName
{
    public function getFilamentName(): string
    {
        return $this->company_name;
    }
}
```

На странице входа и в шапке имена отображаются как текст. Если `getFilamentName()` организации вернул пустую строку, быстрый вход для её сотрудников недоступен. Для запасного названия укажите его прямо в этом методе.

## Демо в Workbench

Выполните команды в клоне репозитория пакета.

```bash
composer install
composer workbench:build
composer workbench:serve
```

Сборка подготавливает локальную SQLite-базу и заполняет список девятью тестовыми аккаунтами в трёх организациях. На узком экране откройте вкладку Quick login. Для обычного входа используйте `alex@example.test` или `anna@example.test` с паролем `password`. После входа кнопка с именем в шапке открывает тот же список. Стрелки перемещают фокус, Enter выбирает аккаунт, Escape закрывает список в шапке. При переключении страница загружается заново с параметрами из адресной строки.

Чтобы проверить фильтры и доступ в режиме SPA, войдите как Alex Rivera, откройте Alex-only dashboard через меню Filament, измените Status и выберите Anna Chen в шапке. Filament вернёт 403 на том же адресе. [Страница входа Workbench](http://127.0.0.1:8000/login)

## Проверки

```bash
composer test
composer lint
composer analyse
bash .github/tests/workbench.sh
bash .github/tests/release.sh
```

Сценарий релиза устанавливает пакет из архива текущего `HEAD`. Для браузерных проверок оставьте Workbench запущенным и выполните команды в другом терминале.

```bash
playwright_dir=$(mktemp -d)
npm install --prefix "$playwright_dir" playwright
"$playwright_dir/node_modules/.bin/playwright" install chromium
NODE_PATH="$playwright_dir/node_modules" node tests/Browser/switcher.cjs
```

## Лицензия

[MIT](LICENSE)
