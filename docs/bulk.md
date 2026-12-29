[← Handbook](README.md) · [Read on VoloWeb](https://voloweb.io/docs/bulk/)

# Issue certificates in bulk

Use a CSV batch for new recipients who share a category, template and signatory. For existing recipients, use [individual issuance](issue.md).

## Prepare the CSV

Open **Credentials → Bulk issuance** and select **Download CSV template**. Keep the original column names and order. Save a comma-separated UTF-8 file with at most 500 data rows and a maximum size of 2 MB.

```csv
name,email,number,designation,unit,start,end,status,issue_date,expires,description,achievement,message
```

- Use one unique email per new recipient. Check that each address belongs to the intended person.
- Leave `number` empty for automatic assignment. A manual ID must be unique and match the category code and issue year.
- Use `YYYY-MM-DD` dates. For internships, supply a designation, start and end dates and `Completed` in `status`.
- Include the issue date and description. Quote cells containing commas. Preserve empty optional columns.

## Validate the import

Select the category, template and active signatory. Choose **CSV file → Validate and preview**. Expand the rows to check the parsed values. Duplicated emails, reserved IDs, existing recipients or an invalid date require correction.

![The bulk importer checks the template, signatory and file before approval.](assets/screens/bulk.png)

If validation fails, correct your source CSV and upload it again. Keep internal agreements and offers in [HR workspace](hr.md).

## Approve and export

An issuer must review every row and authorize the batch. Check **Email each recipient** only if delivery is intended. Choose **Approve batch**. The [cron worker](cron.md) processes queued records.

Open **Previous batches** to follow the results. Use **Export results** with export permission to review each line, ID and message. Keep this file private. Check completed rows before retrying any failures so you avoid duplicate issuance.
