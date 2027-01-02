/** Makes the key at Google. Safe to run twice: it goes on with what is there. */
export const GOOGLE_KEY_COMMANDS = `P="$(gcloud projects list --filter='name="Aquatech zoekcijfers"' --format='value(projectId)' --limit=1)" &&
{ [ -n "$P" ] || { P="aquatech-zoek-$(date +%s)" && gcloud projects create "$P" --name="Aquatech zoekcijfers"; }; } &&
gcloud services enable searchconsole.googleapis.com siteverification.googleapis.com --project="$P" &&
S="website@$P.iam.gserviceaccount.com" &&
{ gcloud iam service-accounts describe "$S" --project="$P" >/dev/null 2>&1 ||
  { gcloud iam service-accounts create website --project="$P" && sleep 10; }; } &&
gcloud iam service-accounts keys create sleutel.json --project="$P" --iam-account="$S" &&
cloudshell download sleutel.json`
