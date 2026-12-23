window.GROMPIL_NAVIGATION = {
    "schemaVersion": 1,
    "application": "grompil",
    "applicationVersion": "0.18.355",
    "defaultLanguage": "nl",
    "languages": [
        "nl",
        "fr",
        "en",
        "de"
    ],
    "groups": [
        {
            "id": "company",
            "i18n": {
                "nl": {
                    "title": "Werkruimte van het bedrijf"
                },
                "fr": {
                    "title": "Espace de travail de l’entreprise"
                },
                "en": {
                    "title": "Company workspace"
                },
                "de": {
                    "title": "Arbeitsbereich des Unternehmens"
                }
            }
        },
        {
            "id": "platform",
            "i18n": {
                "nl": {
                    "title": "Beheer"
                },
                "fr": {
                    "title": "Administration"
                },
                "en": {
                    "title": "Admin"
                },
                "de": {
                    "title": "Verwaltung"
                }
            }
        },
        {
            "id": "public",
            "i18n": {
                "nl": {
                    "title": "home"
                },
                "fr": {
                    "title": "accueil"
                },
                "en": {
                    "title": "home"
                },
                "de": {
                    "title": "Startseite"
                }
            }
        }
    ],
    "items": [
        {
            "id": 18472,
            "module": "companies.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Companies",
                    "description": "Bedrijven, contactgegevens en facturatiegegevens beheren.",
                    "keywords": []
                },
                "fr": {
                    "title": "Sociétés",
                    "description": "Gérer les sociétés, les coordonnées et les informations de facturation.",
                    "keywords": []
                },
                "en": {
                    "title": "Companies",
                    "description": "Manage companies, contact details and billing information.",
                    "keywords": []
                },
                "de": {
                    "title": "Unternehmen",
                    "description": "Unternehmen, Kontaktdaten und Rechnungsinformationen verwalten.",
                    "keywords": []
                }
            },
            "sequence_number": 1,
            "action": "manage"
        },
        {
            "id": 18473,
            "module": "users.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Gebruikers en toegang",
                    "description": "Accounts goedkeuren en toegang beheren.",
                    "keywords": []
                },
                "fr": {
                    "title": "Utilisateurs et accès",
                    "description": "Approuver les comptes et gérer les accès.",
                    "keywords": []
                },
                "en": {
                    "title": "Users and access",
                    "description": "Approve accounts and manage access.",
                    "keywords": []
                },
                "de": {
                    "title": "Benutzer und Zugänge",
                    "description": "Konten genehmigen und Zugänge verwalten.",
                    "keywords": []
                }
            },
            "sequence_number": 2,
            "action": "manage"
        },
        {
            "id": 18474,
            "module": "company_members.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Medewerkers beheren",
                    "description": "Koppel bestaande gebruikers aan een bedrijf en wijs hun een rol toe.",
                    "keywords": []
                },
                "fr": {
                    "title": "Gérer le personnel",
                    "description": "Associez des utilisateurs existants à une entreprise et attribuez-leur un rôle propre à celle-ci.",
                    "keywords": []
                },
                "en": {
                    "title": "Manage staff",
                    "description": "Assign existing users to a company and give them a company-specific role.",
                    "keywords": []
                },
                "de": {
                    "title": "Personal verwalten",
                    "description": "Weisen Sie bestehende Benutzer einem Unternehmen zu und geben Sie ihnen eine unternehmensspezifische Rolle.",
                    "keywords": []
                }
            },
            "sequence_number": 3,
            "action": "manage"
        },
        {
            "id": 18475,
            "module": "company_roles.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Rollen beheren",
                    "description": "Deze rollen en hun rechten gelden alleen binnen dit bedrijf. Systeemrollen blijven vast staan.",
                    "keywords": []
                },
                "fr": {
                    "title": "Gérer les rôles",
                    "description": "Ces rôles et autorisations ne s’appliquent qu’à cette entreprise. Les rôles système restent fixes.",
                    "keywords": []
                },
                "en": {
                    "title": "Manage roles",
                    "description": "These roles and permissions apply only within this company. System roles stay fixed.",
                    "keywords": []
                },
                "de": {
                    "title": "Rollen verwalten",
                    "description": "Diese Rollen und Berechtigungen gelten nur für dieses Unternehmen. Systemrollen bleiben fest.",
                    "keywords": []
                }
            },
            "sequence_number": 4,
            "action": "manage"
        },
        {
            "id": 18476,
            "module": "company_translations.php",
            "group": "company",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Bedrijfsspecifieke vertalingen",
                    "description": "Alleen teksten die afwijken van de algemene taalbestanden worden hier getoond.",
                    "keywords": []
                },
                "fr": {
                    "title": "Traductions propres à la société",
                    "description": "Seuls les textes différents des fichiers de langue généraux sont affichés ici.",
                    "keywords": []
                },
                "en": {
                    "title": "Company-specific translations",
                    "description": "Only texts that differ from the general language files are shown here.",
                    "keywords": []
                },
                "de": {
                    "title": "Unternehmenseigene Übersetzungen",
                    "description": "Hier werden nur Texte angezeigt, die von den allgemeinen Sprachdateien abweichen.",
                    "keywords": []
                }
            },
            "sequence_number": 5,
            "action": "manage"
        },
        {
            "id": 18477,
            "module": "index.php",
            "group": "public",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "home",
                    "description": "Grompil helpt bedrijven hun diensten helder online aan te bieden. Een sobere, snelle en veilige basis, gebouwd met PHP en Bootstrap.",
                    "keywords": []
                },
                "fr": {
                    "title": "accueil",
                    "description": "Grompil aide les entreprises à présenter leurs services en ligne. Une base sobre, rapide et sécurisée, construite avec PHP et Bootstrap.",
                    "keywords": []
                },
                "en": {
                    "title": "home",
                    "description": "Grompil helps businesses present their services online. A clean, fast and secure foundation, built with PHP and Bootstrap.",
                    "keywords": []
                },
                "de": {
                    "title": "Startseite",
                    "description": "Grompil hilft Unternehmen, ihre Dienstleistungen online zu präsentieren. Eine klare, schnelle und sichere Basis, entwickelt mit PHP und Bootstrap.",
                    "keywords": []
                }
            },
            "sequence_number": 6,
            "action": "view"
        },
        {
            "id": 48361,
            "module": "scripts/check_templates.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Templatecontrole",
                    "description": "Controleert templates op ontbrekende vertalingen en templatewaarden.",
                    "keywords": []
                },
                "fr": {
                    "title": "Contrôle des modèles",
                    "description": "Vérifie les traductions et les valeurs manquantes dans les modèles.",
                    "keywords": []
                },
                "en": {
                    "title": "Template check",
                    "description": "Checks templates for missing translations and template values.",
                    "keywords": []
                },
                "de": {
                    "title": "Vorlagenprüfung",
                    "description": "Prüft Vorlagen auf fehlende Übersetzungen und Vorlagenwerte.",
                    "keywords": []
                }
            },
            "sequence_number": 7,
            "action": "manage"
        },
        {
            "id": 16721,
            "module": "translations.php",
            "group": "platform",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Vertalingen",
                    "description": "Vertalingen beheren",
                    "keywords": []
                },
                "fr": {
                    "title": "Traductions",
                    "description": "Traductions",
                    "keywords": []
                },
                "en": {
                    "title": "Translations",
                    "description": "Translations",
                    "keywords": []
                },
                "de": {
                    "title": "Übersetzungen",
                    "description": "Übersetzungen",
                    "keywords": []
                }
            },
            "sequence_number": 8,
            "action": "manage"
        },
        {
            "id": 76506,
            "module": "account.php",
            "group": "platform",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Aanspreektitels en accounttitels beheren.",
                    "description": "Je persoonlijke accountgegevens beheren.",
                    "keywords": []
                },
                "fr": {
                    "title": "Gérer les civilités et titres de compte.",
                    "description": "Gérer les informations de votre compte personnel.",
                    "keywords": []
                },
                "en": {
                    "title": "Manage account salutations and titles.",
                    "description": "Manage your personal account details.",
                    "keywords": []
                },
                "de": {
                    "title": "Anreden und Kontotitel verwalten.",
                    "description": "Persönliche Kontodaten verwalten.",
                    "keywords": []
                }
            },
            "sequence_number": 9,
            "action": "manage"
        },
        {
            "id": 59384,
            "module": "navigation_keywords.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Vertalingen beheren",
                    "description": "Webteksten beheren en taalbestanden publiceren.",
                    "keywords": []
                },
                "fr": {
                    "title": "Gérer les traductions",
                    "description": "Gérer les textes du site et publier les fichiers de langue.",
                    "keywords": []
                },
                "en": {
                    "title": "Manage translations",
                    "description": "Manage website text and publish language files.",
                    "keywords": []
                },
                "de": {
                    "title": "Übersetzungen verwalten",
                    "description": "Webtexte verwalten und Sprachdateien veröffentlichen.",
                    "keywords": []
                }
            },
            "sequence_number": 10,
            "action": "manage"
        },
        {
            "id": 58731,
            "module": "company_security.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "bedrijfsinstellingen beheren",
                    "description": "",
                    "keywords": []
                },
                "fr": {
                    "title": "Gérer les paramètres de l’entreprise",
                    "description": "",
                    "keywords": []
                },
                "en": {
                    "title": "Manage company settings",
                    "description": "",
                    "keywords": []
                },
                "de": {
                    "title": "Unternehmenseinstellungen verwalten",
                    "description": "",
                    "keywords": []
                }
            },
            "sequence_number": 11,
            "action": "manage"
        },
        {
            "id": 93812,
            "module": "company-profile.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Bedrijfsgegevens beheren",
                    "description": "Pas de administratieve gegevens van uw bedrijf aan. Alleen het actieve bedrijf wordt gewijzigd.",
                    "keywords": []
                },
                "fr": {
                    "title": "Gérer les données de l’entreprise",
                    "description": "Modifiez les données administratives de cette entreprise. Cette page concerne uniquement l’entreprise active.",
                    "keywords": []
                },
                "en": {
                    "title": "Manage company details",
                    "description": "Edit this company’s administrative details. This page only changes the active company.",
                    "keywords": []
                },
                "de": {
                    "title": "Firmendaten verwalten",
                    "description": "Bearbeiten Sie die Verwaltungsdaten dieses Unternehmens. Diese Seite ändert nur das aktive Unternehmen.",
                    "keywords": []
                }
            },
            "sequence_number": 12,
            "action": "manage"
        },
        {
            "id": 34470,
            "module": "select-company.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Bedrijven kiezen",
                    "description": "Selecteer een bedrijf of voeg het toe aan het platform.",
                    "keywords": []
                },
                "fr": {
                    "title": "Sélectionner une entreprise",
                    "description": "Sélectionnez une entreprise ou ajoutez-la à la plateforme.",
                    "keywords": []
                },
                "en": {
                    "title": "Select a company",
                    "description": "Select a company or add it to the platform.",
                    "keywords": []
                },
                "de": {
                    "title": "Unternehmen auswählen",
                    "description": "Wählen Sie ein Unternehmen aus oder fügen Sie es der Plattform hinzu.",
                    "keywords": []
                }
            },
            "sequence_number": "12.1",
            "action": "manage"
        },
        {
            "id": 18499,
            "module": "platform-settings.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Platforminstellingen",
                    "description": "Beheer algemene instellingen voor het platform.",
                    "keywords": []
                },
                "fr": {
                    "title": "Paramètres de la plateforme",
                    "description": "Gérer les paramètres généraux de la plateforme.",
                    "keywords": []
                },
                "en": {
                    "title": "Platform settings",
                    "description": "Manage general settings for the platform.",
                    "keywords": []
                },
                "de": {
                    "title": "Plattformeinstellungen",
                    "description": "Allgemeine Einstellungen der Plattform verwalten.",
                    "keywords": []
                }
            },
            "sequence_number": 13,
            "action": "manage"
        },
        {
            "id": 63502,
            "module": "customers.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Klanten",
                    "description": "Beheer de klantgegevens van dit bedrijf.",
                    "keywords": []
                },
                "fr": {
                    "title": "Clients",
                    "description": "Gérer les dossiers clients de cette entreprise.",
                    "keywords": []
                },
                "en": {
                    "title": "Customers",
                    "description": "Manage this company’s customer records.",
                    "keywords": []
                },
                "de": {
                    "title": "Kunden",
                    "description": "Kundendaten dieses Unternehmens verwalten.",
                    "keywords": []
                }
            },
            "sequence_number": 14,
            "action": "manage"
        },
        {
            "id": 63503,
            "module": "customers-list.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Klantenlijst",
                    "description": "Doorzoek en bekijk alle klantgegevens van dit bedrijf.",
                    "keywords": []
                },
                "fr": {
                    "title": "Liste des clients",
                    "description": "Rechercher et consulter toutes les données clients de cette entreprise.",
                    "keywords": []
                },
                "en": {
                    "title": "Customer list",
                    "description": "Search and view all customer data for this company.",
                    "keywords": []
                },
                "de": {
                    "title": "Kundenliste",
                    "description": "Alle Kundendaten dieses Unternehmens durchsuchen und anzeigen.",
                    "keywords": []
                }
            },
            "sequence_number": 15,
            "action": "manage"
        },
        {
            "id": 28614,
            "module": "dd-varia.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Platformlijsten beheren",
                    "description": "Beheer de gedeelde keuzelijsten en hun vertalingen.",
                    "keywords": []
                },
                "fr": {
                    "title": "Gérer les listes de la plateforme",
                    "description": "Gérer les listes de choix partagées et leurs traductions.",
                    "keywords": []
                },
                "en": {
                    "title": "Manage platform lists",
                    "description": "Manage shared dropdown lists and their translations.",
                    "keywords": []
                },
                "de": {
                    "title": "Plattformlisten verwalten",
                    "description": "Gemeinsame Auswahllisten und ihre Übersetzungen verwalten.",
                    "keywords": []
                }
            },
            "sequence_number": "15.1",
            "action": "manage"
        },
        {
            "id": 28615,
            "module": "compounding-galenic-forms.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Galenische vormen beheren",
                    "description": "Beheer per taal de naam, volgorde, zichtbaarheid en geldigheidsduur van galenische vormen. De invoerlijst toont de naam in de taal van de gebruiker en valt terug op Nederlands als die ontbreekt.",
                    "keywords": []
                },
                "fr": {
                    "title": "Gérer les formes galéniques",
                    "description": "Gérez le nom, l’ordre, la visibilité et la durée de validité des formes galéniques dans chaque langue. La liste affiche le nom dans la langue de l’utilisateur et utilise le néerlandais à défaut de traduction.",
                    "keywords": []
                },
                "en": {
                    "title": "Manage galenic forms",
                    "description": "Manage each galenic form name, order, visibility, and validity period in all languages. The selector shows the user’s language and falls back to Dutch when a translation is missing.",
                    "keywords": []
                },
                "de": {
                    "title": "Galenische Formen verwalten",
                    "description": "Verwalten Sie Namen, Reihenfolge, Sichtbarkeit und Gültigkeitsdauer der galenischen Formen in allen Sprachen. Die Auswahlliste zeigt die Sprache des Benutzers und verwendet Niederländisch, wenn eine Übersetzung fehlt.",
                    "keywords": []
                }
            },
            "sequence_number": "15.2",
            "action": "manage"
        },
        {
            "id": 71426,
            "module": "company-products.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Artikelbeheer",
                    "description": "Beheer alleen de CNK-producten die dit bedrijf gebruikt, op voorraad neemt of prijst.",
                    "keywords": []
                },
                "fr": {
                    "title": "Gestion des produits",
                    "description": "Gérez uniquement les produits CNK utilisés, stockés ou tarifés par cette entreprise.",
                    "keywords": []
                },
                "en": {
                    "title": "Product management",
                    "description": "Manage only the CNK products this company uses, stocks or prices.",
                    "keywords": []
                },
                "de": {
                    "title": "Produktverwaltung",
                    "description": "Verwalten Sie nur die CNK-Produkte, die dieses Unternehmen verwendet, lagert oder bepreist.",
                    "keywords": []
                }
            },
            "sequence_number": 16,
            "action": "manage"
        },
        {
            "id": 71427,
            "module": "company-house-specialties.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Huisspecialiteiten",
                    "description": "Beheer huisspecialiteiten met CNK, voorraad en voorraadbewegingen.",
                    "keywords": []
                },
                "fr": {
                    "title": "Spécialités maison",
                    "description": "Gérer les spécialités maison avec leur CNK et leur stock.",
                    "keywords": []
                },
                "en": {
                    "title": "House specialties",
                    "description": "Manage house specialties with CNK, stock and stock movements.",
                    "keywords": []
                },
                "de": {
                    "title": "Hauspräparate",
                    "description": "Hauspräparate mit CNK und Lagerbestand verwalten.",
                    "keywords": []
                }
            },
            "sequence_number": "16.1",
            "action": "manage"
        },
        {
            "id": 74269,
            "module": "dispense.php",
            "group": "company",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Afleveren",
                    "description": "Aflevering voorbereiden",
                    "keywords": []
                },
                "fr": {
                    "title": "Délivrance",
                    "description": "Préparer une délivrance",
                    "keywords": []
                },
                "en": {
                    "title": "Dispense",
                    "description": "Prepare a dispensing",
                    "keywords": []
                },
                "de": {
                    "title": "Abgabe",
                    "description": "Abgabe vorbereiten",
                    "keywords": []
                }
            },
            "sequence_number": 17,
            "action": "manage"
        },
        {
            "id": 63504,
            "module": "mb_caregivers.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Zorgverleners",
                    "description": "Zoek gedeelde zorgverleners of beheer zorgverleners en gegevens van dit bedrijf.",
                    "keywords": []
                },
                "fr": {
                    "title": "Prestataires de soins",
                    "description": "Recherchez des prestataires partagés ou gérez les prestataires et données de cette entreprise.",
                    "keywords": []
                },
                "en": {
                    "title": "Healthcare providers",
                    "description": "Find shared providers or manage providers and details for this company.",
                    "keywords": []
                },
                "de": {
                    "title": "Leistungserbringer",
                    "description": "Suchen Sie gemeinsam genutzte Leistungserbringer oder verwalten Sie die Einträge dieses Unternehmens.",
                    "keywords": []
                }
            },
            "sequence_number": "17.1",
            "action": "manage"
        },
        {
            "id": 79416,
            "module": "company-compounding.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Magistrale bereidingen",
                    "description": "Voer magistralen in, werk het protocol uit en registreer de uitgevoerde wegingen.",
                    "keywords": []
                },
                "fr": {
                    "title": "Préparations magistrales",
                    "description": "Saisissez les préparations magistrales, établissez leur protocole et enregistrez les pesées effectuées.",
                    "keywords": []
                },
                "en": {
                    "title": "Magistral preparations",
                    "description": "Enter preparations, develop the protocol and record the actual weighings.",
                    "keywords": []
                },
                "de": {
                    "title": "Magistrale Zubereitungen",
                    "description": "Magistrale Zubereitungen erfassen, Protokolle erstellen und ausgeführte Wägungen dokumentieren.",
                    "keywords": []
                }
            },
            "sequence_number": "17.2",
            "action": "manage"
        },
        {
            "id": 98201,
            "module": "company-compounding-analysis.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Analyseregister",
                    "description": "Bij levering krijgt iedere pot een eigen serienummer. Vul hier de analyse- en locatiegegevens in.",
                    "keywords": []
                },
                "fr": {
                    "title": "Registre d’analyse",
                    "description": "Chaque pot reçu reçoit son propre numéro de série. Saisissez ici les données d’analyse et de localisation.",
                    "keywords": []
                },
                "en": {
                    "title": "Analysis register",
                    "description": "Each received pot gets its own serial number. Enter the analysis and location details here.",
                    "keywords": []
                },
                "de": {
                    "title": "Analysenregister",
                    "description": "Jeder eingegangene Topf erhält eine eigene Seriennummer. Hier Analyse- und Lagerortdaten eintragen.",
                    "keywords": []
                }
            },
            "sequence_number": "17.3",
            "action": "manage"
        },
        {
            "id": 79417,
            "module": "company-compounding-stock.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Voorraadbereidingen",
                    "description": "Maak voorraadbereidingen aan en raadpleeg de batchhistoriek.",
                    "keywords": []
                },
                "fr": {
                    "title": "Préparations en stock",
                    "description": "Créer des préparations en stock et consulter leur historique par lot.",
                    "keywords": []
                },
                "en": {
                    "title": "Stock preparations",
                    "description": "Create stock preparations and review batch history.",
                    "keywords": []
                },
                "de": {
                    "title": "Lagerzubereitungen",
                    "description": "Lagerzubereitungen erfassen und Chargenverlauf einsehen.",
                    "keywords": []
                }
            },
            "sequence_number": "17.4",
            "action": "manage"
        },
        {
            "id": 79418,
            "module": "company-compounding-semi-finished.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Halffabricaten",
                    "description": "Beheer halffabricaten die alleen als protocolcomponent worden gebruikt.",
                    "keywords": []
                },
                "fr": {
                    "title": "Produits semi-finis",
                    "description": "Gérer les produits semi-finis utilisés uniquement dans le protocole.",
                    "keywords": []
                },
                "en": {
                    "title": "Semi-finished products",
                    "description": "Manage semi-finished products used only as protocol components.",
                    "keywords": []
                },
                "de": {
                    "title": "Halbfertigerzeugnisse",
                    "description": "Halbfertigerzeugnisse verwalten, die nur im Protokoll verwendet werden.",
                    "keywords": []
                }
            },
            "sequence_number": "17.5",
            "action": "manage"
        },
        {
            "id": 98202,
            "module": "company-settings.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Instellingen – algemeen",
                    "description": "Beheer de algemene instellingen van dit bedrijf. Alleen bedrijfsbeheerders hebben toegang.",
                    "keywords": []
                },
                "fr": {
                    "title": "Paramètres généraux",
                    "description": "Gérez les paramètres généraux de cette entreprise. Cette page est réservée aux administrateurs de l’entreprise.",
                    "keywords": []
                },
                "en": {
                    "title": "General settings",
                    "description": "Manage this company’s general settings. Only company administrators can access this page.",
                    "keywords": []
                },
                "de": {
                    "title": "Allgemeine Einstellungen",
                    "description": "Verwalten Sie die allgemeinen Einstellungen dieses Unternehmens. Diese Seite ist Unternehmensadministratoren vorbehalten.",
                    "keywords": []
                }
            },
            "sequence_number": "17.6",
            "action": "manage"
        },
        {
            "id": 74270,
            "module": "compound-products-test.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Magistrale grondstoffen testen",
                    "description": "Doorzoek de grondstoffencatalogus en bekijk de gekoppelde bronidentificaties en RIZIV-terugbetalingsgegevens.",
                    "keywords": []
                },
                "fr": {
                    "title": "Tester les matières premières magistrales",
                    "description": "Rechercher dans le catalogue des matières premières et consulter les identifiants de source et données de remboursement INAMI associés.",
                    "keywords": []
                },
                "en": {
                    "title": "Test compounding raw materials",
                    "description": "Search the raw-material catalogue and view its linked source identifiers and RIZIV reimbursement data.",
                    "keywords": []
                },
                "de": {
                    "title": "Magistrale Rohstoffe testen",
                    "description": "Den Rohstoffkatalog durchsuchen und verknüpfte Quellenkennungen sowie RIZIV-Erstattungsdaten anzeigen.",
                    "keywords": []
                }
            },
            "sequence_number": 18,
            "action": "manage"
        },
        {
            "id": 74268,
            "module": "sam-products-test.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "SAM-producten testen",
                    "description": "Test de productzoeking op CNK of voorschriftnaam in de Nederlandstalige en Franstalige SAM-gegevens.",
                    "keywords": []
                },
                "fr": {
                    "title": "Tester les produits SAM",
                    "description": "Tester la recherche de produits par CNK ou nom de prescription dans les données SAM en néerlandais et en français.",
                    "keywords": []
                },
                "en": {
                    "title": "Test SAM products",
                    "description": "Test product search by CNK or prescription name in the Dutch and French SAM data.",
                    "keywords": []
                },
                "de": {
                    "title": "SAM-Produkte testen",
                    "description": "Produktsuche nach CNK oder Verschreibungsname in den niederländischen und französischen SAM-Daten testen.",
                    "keywords": []
                }
            },
            "sequence_number": "18.1",
            "action": "manage"
        },
        {
            "id": 74271,
            "module": "apb-products-test.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "APB-producten testen",
                    "description": "Controleer CNK-, GTIN-, naam- en tariefgegevens uit de APB-catalogus.",
                    "keywords": []
                },
                "fr": {
                    "title": "Tester les produits APB",
                    "description": "Vérifier les données CNK, GTIN, nom et tarif du catalogue APB.",
                    "keywords": []
                },
                "en": {
                    "title": "Test APB products",
                    "description": "Check CNK, GTIN, name and tariff data from the APB catalogue.",
                    "keywords": []
                },
                "de": {
                    "title": "APB-Produkte testen",
                    "description": "CNK-, GTIN-, Namens- und Tarifdaten aus dem APB-Katalog prüfen.",
                    "keywords": []
                }
            },
            "sequence_number": "18.2",
            "action": "manage"
        },
        {
            "id": 18536,
            "module": "platform-dispensing-keys.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Functietoetsen per pagina",
                    "description": "Stel per pagina de toetsen F1–F12 en Ctrl+F1–Ctrl+F12 in. De platformbeheerder beheert ook de standaard voor Shift+F1–Shift+F12; bedrijfsbeheerders kunnen die laatste toetsen per bedrijf overschrijven.",
                    "keywords": []
                },
                "fr": {
                    "title": "Touches de fonction par page",
                    "description": "Configurez F1–F12 et Ctrl+F1–Ctrl+F12 pour chaque page. L’administrateur de la plateforme définit aussi les valeurs par défaut de Maj+F1–Maj+F12 ; les administrateurs de société peuvent remplacer ces touches Maj pour leur société.",
                    "keywords": []
                },
                "en": {
                    "title": "Function keys per page",
                    "description": "Configure F1–F12 and Ctrl+F1–Ctrl+F12 for each page. The platform administrator also sets the defaults for Shift+F1–Shift+F12; company administrators can override those Shift keys per company.",
                    "keywords": []
                },
                "de": {
                    "title": "Funktionstasten pro Seite",
                    "description": "Konfigurieren Sie F1–F12 und Strg+F1–Strg+F12 für jede Seite. Der Plattformadministrator legt auch die Standardbelegung für Umschalt+F1–Umschalt+F12 fest; Unternehmensadministratoren können diese Umschalttasten je Unternehmen überschreiben.",
                    "keywords": []
                }
            },
            "sequence_number": 19,
            "action": "manage"
        },
        {
            "id": 91347,
            "module": "dispensing-history.php",
            "group": "company",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Afleverhistoriek",
                    "description": "Overzicht van alle afgewerkte afleveringen binnen dit bedrijf.",
                    "keywords": []
                },
                "fr": {
                    "title": "Historique des délivrances",
                    "description": "Vue d’ensemble des délivrances terminées dans cette entreprise.",
                    "keywords": []
                },
                "en": {
                    "title": "Dispensing history",
                    "description": "Overview of completed dispensing within this company.",
                    "keywords": []
                },
                "de": {
                    "title": "Abgabeverlauf",
                    "description": "Übersicht der abgeschlossenen Abgaben dieses Unternehmens.",
                    "keywords": []
                }
            },
            "sequence_number": 20,
            "action": "manage"
        },
        {
            "id": 91348,
            "module": "login-history.php",
            "group": "company",
            "public_visibility": true,
            "i18n": {
                "nl": {
                    "title": "Loginhistoriek",
                    "description": "Bekijk wie zich bij dit bedrijf aanmeldde of afmeldde, wanneer dat gebeurde en vanaf welk IP-adres.",
                    "keywords": []
                },
                "fr": {
                    "title": "Historique des connexions",
                    "description": "Consultez qui s’est connecté à cette entreprise ou en est sorti, à quel moment et depuis quelle adresse IP.",
                    "keywords": []
                },
                "en": {
                    "title": "Login history",
                    "description": "See who signed in to or out of this company, when it happened and the IP address used.",
                    "keywords": []
                },
                "de": {
                    "title": "Anmeldeverlauf",
                    "description": "Sehen Sie, wer sich bei diesem Unternehmen an- oder abgemeldet hat, wann dies geschah und von welcher IP-Adresse.",
                    "keywords": []
                }
            },
            "sequence_number": 21,
            "action": "manage"
        },
        {
            "id": 72194,
            "module": "release-notes.php",
            "group": "platform",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Wat is nieuw in Grompil?",
                    "description": "Overzicht van vooruitgang, wijzigingen en verbeteringen in de software.",
                    "keywords": []
                },
                "fr": {
                    "title": "Nouveautés dans Grompil",
                    "description": "Aperçu des avancées, changements et améliorations du logiciel.",
                    "keywords": []
                },
                "en": {
                    "title": "What’s new in Grompil?",
                    "description": "An overview of progress, changes, and improvements to the software.",
                    "keywords": []
                },
                "de": {
                    "title": "Neuigkeiten in Grompil",
                    "description": "Übersicht über Fortschritte, Änderungen und Verbesserungen der Software.",
                    "keywords": []
                }
            },
            "sequence_number": "21.1",
            "action": "view"
        },
        {
            "id": 58734,
            "module": "dispensing-locks.php",
            "group": "company",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Open receptcorrecties",
                    "description": "Bekijk open correctiesessies van dit bedrijf. Een lock kan pas worden vrijgegeven na minstens 15 minuten zonder activiteit.",
                    "keywords": []
                },
                "fr": {
                    "title": "Corrections de prescription ouvertes",
                    "description": "Consultez les sessions de correction ouvertes pour cette entreprise. Un verrou ne peut être libéré qu’après au moins 15 minutes d’inactivité.",
                    "keywords": []
                },
                "en": {
                    "title": "Open prescription corrections",
                    "description": "Review open correction sessions for this company. A lock can only be released after at least 15 minutes without activity.",
                    "keywords": []
                },
                "de": {
                    "title": "Offene Rezeptkorrekturen",
                    "description": "Offene Korrektursitzungen dieses Unternehmens anzeigen. Eine Sperre kann erst nach mindestens 15 Minuten ohne Aktivität freigegeben werden.",
                    "keywords": []
                }
            },
            "sequence_number": 22,
            "action": "manage"
        },
        {
            "id": 98042,
            "module": "company-function-keys.php",
            "group": "company",
            "public_visibility": false,
            "i18n": {
                "nl": {
                    "title": "Eigen functietoetsen",
                    "description": "Bedrijfsbeheerders kunnen Shift+F1–Shift+F12 per pagina instellen. Laat een toets op Overnemen staan om de platforminstelling te gebruiken.",
                    "keywords": []
                },
                "fr": {
                    "title": "Touches de fonction de la société",
                    "description": "Les administrateurs de société peuvent configurer Maj+F1–Maj+F12 par page. Choisissez Hériter pour utiliser le réglage de la plateforme.",
                    "keywords": []
                },
                "en": {
                    "title": "Company function keys",
                    "description": "Company administrators can configure Shift+F1–Shift+F12 per page. Leave a key set to Inherit to use the platform assignment.",
                    "keywords": []
                },
                "de": {
                    "title": "Unternehmens-Funktionstasten",
                    "description": "Unternehmensadministratoren können Umschalt+F1–Umschalt+F12 pro Seite konfigurieren. Wählen Sie Übernehmen, um die Plattformbelegung zu verwenden.",
                    "keywords": []
                }
            },
            "sequence_number": 36,
            "action": "manage"
        }
    ],
    "managerI18n": {
        "nl": {
            "manager_add_company_group": "＋ Bedrijfsblok",
            "manager_add_link": "＋ Link",
            "manager_add_link_title": "Link toevoegen",
            "manager_add_page": "blad toevoegen",
            "manager_add_page_help": "Hulp bij het toevoegen en beheren van bladen (opent in een nieuw tabblad)",
            "manager_add_platform_group": "＋ Grompil-blok",
            "manager_background_color": "Achtergrondkleur",
            "manager_base_url": "Basisadres van Grompil",
            "manager_cancel": "Annuleren",
            "manager_choose_file": "Bestand kiezen",
            "manager_close": "Sluiten",
            "manager_column_one": "1 kolom",
            "manager_column_three": "3 kolommen",
            "manager_column_two": "2 kolommen",
            "manager_columns": "Kolomindeling",
            "manager_company": "Bedrijf",
            "manager_company_group_title": "Bedrijfsblok toevoegen",
            "manager_count_many": "{count} functies en links",
            "manager_count_one": "{count} functie of link",
            "manager_delete_group": "Blok verwijderen",
            "manager_delete_link": "Link verwijderen",
            "manager_drop_company": "Sleep bedrijfslinks hiernaartoe",
            "manager_drop_platform": "Sleep vaste Grompil-links hiernaartoe",
            "manager_edit_group_page_title": "Bloknaam of blad wijzigen",
            "manager_edit_group_title": "Bloknaam wijzigen",
            "manager_edit_link": "Link aanpassen",
            "manager_empty_page": "Dit blad is leeg. Voeg een bedrijfsblok toe en plaats er je links in.",
            "manager_export_json": "Exporteren",
            "manager_favorite_add": "Maak favoriet",
            "manager_favorite_remove": "Verwijder favoriet",
            "manager_favorites": "☆ Favorieten",
            "manager_favorites_only": "★ Alleen favorieten",
            "manager_first_group": "Maak eerst een bedrijfsblok op dit blad aan.",
            "manager_group": "Blok",
            "manager_group_name": "Naam van het blok",
            "manager_group_options": "Blokopties",
            "manager_home": "Navigatie",
            "manager_import_json": "JSON importeren",
            "manager_language": "Taal",
            "manager_module_count": "URL-modules",
            "manager_module_empty": "Geen webmodules gevonden.",
            "manager_module_list": "Module lijst",
            "manager_module_list_intro": "Automatisch overzicht van PHP-ingangen die via een Grompil-URL bereikbaar zijn. Toegang kan afhankelijk zijn van login en rechten.",
            "manager_module_name": "Modulenaam",
            "manager_module_open": "Openen ↗",
            "manager_module_path": "Bestand / URL",
            "manager_link_name": "Naam",
            "manager_link_url": "Webadres of pad",
            "manager_local": "Lokaal",
            "manager_make_group": "Blok maken",
            "manager_move_group": "Blok verslepen",
            "manager_page": "Blad",
            "manager_page_name": "Naam van het blad",
            "manager_page_number": "blad{number}",
            "manager_pages": "Bladen",
            "manager_platform_group_title": "Vast Grompil-blok toevoegen",
            "manager_platform_operator": "Platformbeheerder",
            "manager_rename_group": "Naam wijzigen",
            "manager_rename_group_page": "Naam of blad wijzigen",
            "manager_rename_page": "Bladnaam wijzigen",
            "manager_rename_page_label": "{name} hernoemen",
            "manager_reset_color": "Standaardkleur herstellen",
            "manager_save": "Bewaren",
            "manager_save_color": "Kleur bewaren",
            "manager_save_name": "Naam bewaren",
            "manager_search": "Zoek functies, omschrijvingen of trefwoorden…",
            "manager_settings": "Instellingen",
            "manager_settings_title": "Verbinding",
            "manager_show_all": "Alle functies",
            "manager_text_larger": "Tekst groter",
            "manager_text_normal": "Normale tekstgrootte",
            "manager_text_size": "Tekstgrootte",
            "manager_text_smaller": "Tekst kleiner",
            "manager_unavailable": "SaaS niet bereikbaar",
            "nav_logout": "Uitloggen"
        },
        "fr": {
            "manager_add_company_group": "＋ Bloc entreprise",
            "manager_add_link": "＋ Lien",
            "manager_add_link_title": "Ajouter un lien",
            "manager_add_page": "ajouter une feuille",
            "manager_add_page_help": "Aide sur l’ajout et la gestion des feuilles (s’ouvre dans un nouvel onglet)",
            "manager_add_platform_group": "＋ Bloc Grompil",
            "manager_background_color": "Couleur de fond",
            "manager_base_url": "Adresse de base de Grompil",
            "manager_cancel": "Annuler",
            "manager_choose_file": "Choisir un fichier",
            "manager_close": "Fermer",
            "manager_column_one": "1 colonne",
            "manager_column_three": "3 colonnes",
            "manager_column_two": "2 colonnes",
            "manager_columns": "Disposition des colonnes",
            "manager_company": "Entreprise",
            "manager_company_group_title": "Ajouter un bloc entreprise",
            "manager_count_many": "{count} fonctions et liens",
            "manager_count_one": "{count} fonction ou lien",
            "manager_delete_group": "Supprimer le bloc",
            "manager_delete_link": "Supprimer le lien",
            "manager_drop_company": "Déposez les liens de l’entreprise ici",
            "manager_drop_platform": "Déposez les liens Grompil fixes ici",
            "manager_edit_group_page_title": "Modifier le nom du bloc ou la feuille",
            "manager_edit_group_title": "Renommer le bloc",
            "manager_edit_link": "Modifier le lien",
            "manager_empty_page": "Cette feuille est vide. Ajoutez un bloc entreprise et vos liens.",
            "manager_export_json": "Exporter",
            "manager_favorite_add": "Ajouter aux favoris",
            "manager_favorite_remove": "Retirer des favoris",
            "manager_favorites": "☆ Favoris",
            "manager_favorites_only": "★ Favoris uniquement",
            "manager_first_group": "Créez d’abord un bloc entreprise sur cette feuille.",
            "manager_group": "Bloc",
            "manager_group_name": "Nom du bloc",
            "manager_group_options": "Options du bloc",
            "manager_home": "Navigation",
            "manager_import_json": "Importer JSON",
            "manager_language": "Langue",
            "manager_module_count": "modules URL",
            "manager_module_empty": "Aucun module web trouvé.",
            "manager_module_list": "Liste des modules",
            "manager_module_list_intro": "Inventaire automatique des points d’entrée PHP accessibles par une URL Grompil. L’accès peut dépendre de la connexion et des autorisations.",
            "manager_module_name": "Nom du module",
            "manager_module_open": "Ouvrir ↗",
            "manager_module_path": "Fichier / URL",
            "manager_link_name": "Nom",
            "manager_link_url": "Adresse web ou chemin",
            "manager_local": "Local",
            "manager_make_group": "Créer le bloc",
            "manager_move_group": "Déplacer le bloc",
            "manager_page": "Feuille",
            "manager_page_name": "Nom de la feuille",
            "manager_page_number": "feuille{number}",
            "manager_pages": "Feuilles",
            "manager_platform_group_title": "Ajouter un bloc Grompil fixe",
            "manager_platform_operator": "Administrateur de plateforme",
            "manager_rename_group": "Renommer",
            "manager_rename_group_page": "Modifier le nom ou la feuille",
            "manager_rename_page": "Renommer la feuille",
            "manager_rename_page_label": "Renommer {name}",
            "manager_reset_color": "Rétablir la couleur par défaut",
            "manager_save": "Enregistrer",
            "manager_save_color": "Enregistrer la couleur",
            "manager_save_name": "Enregistrer le nom",
            "manager_search": "Rechercher des fonctions, descriptions ou mots-clés…",
            "manager_settings": "Paramètres",
            "manager_settings_title": "Connexion",
            "manager_show_all": "Toutes les fonctions",
            "manager_text_larger": "Agrandir le texte",
            "manager_text_normal": "Taille normale",
            "manager_text_size": "Taille du texte",
            "manager_text_smaller": "Réduire le texte",
            "manager_unavailable": "SaaS indisponible",
            "nav_logout": "Déconnexion"
        },
        "en": {
            "manager_add_company_group": "＋ Company block",
            "manager_add_link": "＋ Link",
            "manager_add_link_title": "Add link",
            "manager_add_page": "add sheet",
            "manager_add_page_help": "Help with adding and managing sheets (opens in a new tab)",
            "manager_add_platform_group": "＋ Grompil block",
            "manager_background_color": "Background color",
            "manager_base_url": "Grompil base address",
            "manager_cancel": "Cancel",
            "manager_choose_file": "Choose file",
            "manager_close": "Close",
            "manager_column_one": "1 column",
            "manager_column_three": "3 columns",
            "manager_column_two": "2 columns",
            "manager_columns": "Column layout",
            "manager_company": "Company",
            "manager_company_group_title": "Add company block",
            "manager_count_many": "{count} functions and links",
            "manager_count_one": "{count} function or link",
            "manager_delete_group": "Delete block",
            "manager_delete_link": "Delete link",
            "manager_drop_company": "Drag company links here",
            "manager_drop_platform": "Drag fixed Grompil links here",
            "manager_edit_group_page_title": "Change block name or sheet",
            "manager_edit_group_title": "Rename block",
            "manager_edit_link": "Edit link",
            "manager_empty_page": "This sheet is empty. Add a company block and place your links in it.",
            "manager_export_json": "Export",
            "manager_favorite_add": "Add favorite",
            "manager_favorite_remove": "Remove favorite",
            "manager_favorites": "☆ Favorites",
            "manager_favorites_only": "★ Favorites only",
            "manager_first_group": "Create a company block on this sheet first.",
            "manager_group": "Block",
            "manager_group_name": "Block name",
            "manager_group_options": "Block options",
            "manager_home": "Navigation",
            "manager_import_json": "Import JSON",
            "manager_language": "Language",
            "manager_module_count": "URL modules",
            "manager_module_empty": "No web modules found.",
            "manager_module_list": "Module list",
            "manager_module_list_intro": "Automatically generated list of PHP entry points reachable through a Grompil URL. Access may depend on login and permissions.",
            "manager_module_name": "Module name",
            "manager_module_open": "Open ↗",
            "manager_module_path": "File / URL",
            "manager_link_name": "Name",
            "manager_link_url": "Web address or path",
            "manager_local": "Local",
            "manager_make_group": "Create block",
            "manager_move_group": "Drag block",
            "manager_page": "Sheet",
            "manager_page_name": "Sheet name",
            "manager_page_number": "sheet{number}",
            "manager_pages": "Sheets",
            "manager_platform_group_title": "Add fixed Grompil block",
            "manager_platform_operator": "Platform administrator",
            "manager_rename_group": "Rename",
            "manager_rename_group_page": "Change name or sheet",
            "manager_rename_page": "Rename sheet",
            "manager_rename_page_label": "Rename {name}",
            "manager_reset_color": "Restore default color",
            "manager_save": "Save",
            "manager_save_color": "Save color",
            "manager_save_name": "Save name",
            "manager_search": "Search functions, descriptions or keywords…",
            "manager_settings": "Settings",
            "manager_settings_title": "Connection",
            "manager_show_all": "All functions",
            "manager_text_larger": "Larger text",
            "manager_text_normal": "Normal text size",
            "manager_text_size": "Text size",
            "manager_text_smaller": "Smaller text",
            "manager_unavailable": "SaaS unavailable",
            "nav_logout": "Sign out"
        },
        "de": {
            "manager_add_company_group": "＋ Unternehmensblock",
            "manager_add_link": "＋ Link",
            "manager_add_link_title": "Link hinzufügen",
            "manager_add_page": "Blatt hinzufügen",
            "manager_add_page_help": "Hilfe zum Hinzufügen und Verwalten von Blättern (öffnet in einem neuen Tab)",
            "manager_add_platform_group": "＋ Grompil-Block",
            "manager_background_color": "Hintergrundfarbe",
            "manager_base_url": "Grompil-Basisadresse",
            "manager_cancel": "Abbrechen",
            "manager_choose_file": "Datei auswählen",
            "manager_close": "Schließen",
            "manager_column_one": "1 Spalte",
            "manager_column_three": "3 Spalten",
            "manager_column_two": "2 Spalten",
            "manager_columns": "Spaltenaufteilung",
            "manager_company": "Unternehmen",
            "manager_company_group_title": "Unternehmensblock hinzufügen",
            "manager_count_many": "{count} Funktionen und Links",
            "manager_count_one": "{count} Funktion oder Link",
            "manager_delete_group": "Block löschen",
            "manager_delete_link": "Link löschen",
            "manager_drop_company": "Unternehmenslinks hierher ziehen",
            "manager_drop_platform": "Feste Grompil-Links hierher ziehen",
            "manager_edit_group_page_title": "Blockname oder Blatt ändern",
            "manager_edit_group_title": "Block umbenennen",
            "manager_edit_link": "Link bearbeiten",
            "manager_empty_page": "Dieses Blatt ist leer. Fügen Sie einen Unternehmensblock und Ihre Links hinzu.",
            "manager_export_json": "Exportieren",
            "manager_favorite_add": "Zu Favoriten hinzufügen",
            "manager_favorite_remove": "Aus Favoriten entfernen",
            "manager_favorites": "☆ Favoriten",
            "manager_favorites_only": "★ Nur Favoriten",
            "manager_first_group": "Erstellen Sie zuerst einen Unternehmensblock auf diesem Blatt.",
            "manager_group": "Block",
            "manager_group_name": "Blockname",
            "manager_group_options": "Blockoptionen",
            "manager_home": "Navigation",
            "manager_import_json": "JSON importieren",
            "manager_language": "Sprache",
            "manager_module_count": "URL-Module",
            "manager_module_empty": "Keine Webmodule gefunden.",
            "manager_module_list": "Modulliste",
            "manager_module_list_intro": "Automatisch erstellte Liste der PHP-Einstiegspunkte, die über eine Grompil-URL erreichbar sind. Der Zugriff kann eine Anmeldung und Berechtigungen erfordern.",
            "manager_module_name": "Modulname",
            "manager_module_open": "Öffnen ↗",
            "manager_module_path": "Datei / URL",
            "manager_link_name": "Name",
            "manager_link_url": "Webadresse oder Pfad",
            "manager_local": "Lokal",
            "manager_make_group": "Block erstellen",
            "manager_move_group": "Block verschieben",
            "manager_page": "Blatt",
            "manager_page_name": "Blattname",
            "manager_page_number": "Blatt{number}",
            "manager_pages": "Blätter",
            "manager_platform_group_title": "Festen Grompil-Block hinzufügen",
            "manager_platform_operator": "Plattformadministrator",
            "manager_rename_group": "Umbenennen",
            "manager_rename_group_page": "Name oder Blatt ändern",
            "manager_rename_page": "Blatt umbenennen",
            "manager_rename_page_label": "{name} umbenennen",
            "manager_reset_color": "Standardfarbe wiederherstellen",
            "manager_save": "Speichern",
            "manager_save_color": "Farbe speichern",
            "manager_save_name": "Namen speichern",
            "manager_search": "Funktionen, Beschreibungen oder Stichwörter suchen…",
            "manager_settings": "Einstellungen",
            "manager_settings_title": "Verbindung",
            "manager_show_all": "Alle Funktionen",
            "manager_text_larger": "Text vergrößern",
            "manager_text_normal": "Normale Textgröße",
            "manager_text_size": "Textgröße",
            "manager_text_smaller": "Text verkleinern",
            "manager_unavailable": "SaaS nicht erreichbar",
            "nav_logout": "Abmelden"
        }
    }
};
