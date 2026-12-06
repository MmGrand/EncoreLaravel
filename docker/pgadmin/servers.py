import json
import os


server = {
    "Servers": {
        "1": {
            "Name": "Encore PostgreSQL",
            "Group": "Servers",
            "Host": "postgres",
            "Port": 5432,
            "MaintenanceDB": os.environ["POSTGRES_DB"],
            "Username": os.environ["POSTGRES_USER"],
            "SSLMode": "prefer",
        }
    }
}

with open(os.environ["PGADMIN_SERVER_JSON_FILE"], "w", encoding="utf-8") as file:
    json.dump(server, file)
