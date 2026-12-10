# classeGeral

ClasseGeral is a PHP package that provides core functionality for general-purpose operations. This package is designed to be simple and easy to use, making it a great choice for developers looking to streamline their PHP projects.

## Installation

You can install the package via Composer. Run the following command in your terminal:

```
composer require your-vendor/classegeral
```

Replace `your-vendor` with your actual vendor name.

## Usage

To use the `ClasseGeral` class, include the autoload file and create an instance of the class:

```php
require 'vendor/autoload.php';

use YourVendor\ClasseGeral;

$classeGeral = new ClasseGeral();
// Call methods on the $classeGeral instance
```

## Optional authentication / authorization policy

By default, `api-back` does **not** enforce authentication or permissions, preserving compatibility with existing systems.

A project can optionally create:

```text
api/backLocal/authPolicy.php
```

The middleware loads that file only when it exists. It can define public routes, session enforcement, and per-project authorization. Projects without the file keep the old behavior.

See [docs/auth-policy.md](docs/auth-policy.md) for the contract, example, `classeGeral` guidance and rollout steps.

## Contributing

If you would like to contribute to this project, please fork the repository and submit a pull request. 

## License

This project is licensed under the MIT License. See the LICENSE file for more details.