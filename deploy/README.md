# LinkAce Helm Chart (BETA)

This Helm chart can be used to deploy LinkAce to your Kubernetes cluster. Please note that this chart deploys the
full application stack by default, including a MariaDB database, Redis for caching, and Meilisearch for search. It is possible to use existing
database, Redis, or Meilisearch services. Please see the values.yml file for details.

This Helm Chart is currently a beta version. Please give feedback if you are using it.


## Overview

The following resources will be created during the deployment of LinkAce:

- Deployment for LinkAce itself including
  - a Service
  - an Ingress
  - a Secret for the configuration and passwords
  - PersistentVolumeClaim for both logs and backups
  - a cronjob which runs every minute to properly execute scheduled commands
  - if autoscaling is enabled
    - a HorizontalPodAutoscaler for the LinkAce container
- if MariaDB, Redis, or Meilisearch are enabled
  - an additional Deployment including MariaDB, Redis, and Meilisearch
  - Services for the enabled applications
  - PersistentVolumeClaims for the enabled applications


## Requirements

- a working Kubernetes cluster
- `kubectl` installed and configured to access your cluster
- `helm` installed


## Deployment

### Prepare the environment variables

To be able to correctly use LinkAce you have to adjust some parts of the configuration **before** the deployment. 
Please open the `.env.k8s` file and do the following adjustments: 

- Please run `docker run --rm linkace/linkace php artisan key:generate --show` and set the output as the `APP_KEY` variable.
- Change the database password at `DB_PASSWORD` from the current value to something unique and secure.
- Change the redis password at `REDIS_PASSWORD` from the current value to something unique and secure.
- Change the Meilisearch key at `MEILISEARCH_KEY` from the current value to something unique and secure.
- Configure sending emails from LinkAce by adjusting the settings starting with `MAIL`. 

LinkAce stores the configuration from the .env.k8s file as a Secret in Kubernetes, as there is sensible data which should
not be exposed as regular environment variables.

### Adjust the Kubernetes deployment configuration (optional)

You may change certain settings of the deployment such as the allowed resources, volume sizes or database version used.
Depending on the type of changes you want to do, you may either
- pass specific options directly to helm with
  ```
  helm upgrade linkace ./linkace --set database.volumeSize=2Gi
  ```
- or change the values directly in the `values.yml`.

> Please be advised that enabling autoscaling must NOT be turned on if you have the database, Redis, or Meilisearch enabled! 

### Deploy the application for the first time

```bash
cd deploy
helm install linkace ./linkace
```

To deploy LinkAce without a database, Redis, and Meilisearch, first update `.env.k8s` to point to your external services or set `APP_SEARCH_DRIVER=database`. Then use this command:

```bash
helm install linkace ./linkace --set database.enabled=false --set redis.enabled=false --set meilisearch.enabled=false
```

### Update an existing LinkAce deployment

```bash
cd deploy
helm upgrade linkace ./linkace
```

#### Upgrading to chart version 1.2.0

Before chart version 1.2.0, the backup volume was mounted at `/app/storage/app/backups/LinkAce`. Backups are stored in a folder named after `APP_NAME` (default: `linkace-backup`), so they were only kept on the volume if you had set `APP_NAME=LinkAce`. The volume is now mounted at `/app/storage/app/backups`, so backups are kept for any `APP_NAME`.

If you had set `APP_NAME=LinkAce`, your existing backups are now in the root of the volume. Move them into the `LinkAce` folder once after the upgrade, so LinkAce can list and clean them up again. Use `kubectl get deployments` to find the name of the LinkAce deployment:

```bash
kubectl exec deploy/<linkace-deployment> -- sh -c 'cd /app/storage/app/backups && mkdir -p LinkAce && mv *.zip LinkAce/'
```

If you did not set `APP_NAME`, there is nothing to move.

Before chart version 1.2.0, any value in `.env.k8s` containing a `=` was left out of the Secret. This includes every `APP_KEY` created with `key:generate`, as these end with `=`. Without the key, each LinkAce pod created its own key, which was lost when the pod restarted. Chart version 1.2.0 passes all values correctly and refuses to deploy if `APP_KEY` is missing or still the example value.

After the upgrade, LinkAce uses the `APP_KEY` from `.env.k8s` for the first time:

- All users are logged out once.
- Users who enabled two-factor authentication before the upgrade cannot log in with it anymore, because it was set up with a key that no longer exists. They have to turn it off and set it up again. If a user cannot log in at all, an administrator can turn it off by clearing the `two_factor_secret` and `two_factor_recovery_codes` columns of the user in the `users` table.

### Remove an existing LinkAce deployment

```bash
cd deploy
helm uninstall linkace
```
