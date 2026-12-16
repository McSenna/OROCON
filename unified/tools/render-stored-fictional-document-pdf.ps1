$ErrorActionPreference='Stop'
Add-Type -AssemblyName System.Runtime.WindowsRuntime
$null=[Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime]
$null=[Windows.Data.Pdf.PdfDocument,Windows.Data.Pdf,ContentType=WindowsRuntime]
$null=[Windows.Storage.Streams.InMemoryRandomAccessStream,Windows.Storage.Streams,ContentType=WindowsRuntime]
function Wait-Operation($Operation,[Type]$ResultType) {
  $method=[System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.IsGenericMethodDefinition -and $_.GetGenericArguments().Count -eq 1 -and $_.GetParameters().Count -eq 1 } | Select-Object -First 1
  $task=$method.MakeGenericMethod($ResultType).Invoke($null,@($Operation))
  if (-not $task.Wait(20000)) { throw 'PDF_READER_DEADLINE' }
  return $task.Result
}
function Wait-Action($Operation) {
  $method=[System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and -not $_.IsGenericMethod -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction' } | Select-Object -First 1
  $task=$method.Invoke($null,@($Operation))
  if (-not $task.Wait(20000)) { throw 'PDF_READER_DEADLINE' }
}
$base='C:\xampp\htdocs\oroconnect\development\defense2\unified'
$inputRoot=Join-Path $base 'docs\verification\document-pdf-20261210-r1\compiled-browser-r10'
$outputRoot=Join-Path $base 'docs\verification\document-pdf-20261210-r1\native-stored-pdf-render-r1'
if (Test-Path -LiteralPath $outputRoot) { throw 'PRESERVE_NATIVE_PDF_READER_EVIDENCE' }
$null=New-Item -ItemType Directory -Path $outputRoot
foreach($id in 10,11,12) {
  $source=[System.IO.Path]::GetFullPath((Join-Path $inputRoot "fictional-request-$id-approved.pdf"))
  if (-not $source.StartsWith($inputRoot+[System.IO.Path]::DirectorySeparatorChar)) { throw 'FIXED_FICTIONAL_PATH_REQUIRED' }
  $file=Wait-Operation ([Windows.Storage.StorageFile]::GetFileFromPathAsync($source)) ([Windows.Storage.StorageFile])
  $pdf=Wait-Operation ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($file)) ([Windows.Data.Pdf.PdfDocument])
  if ($pdf.PageCount -ne 1) { throw 'ONE_PAGE_DOCUMENT_REQUIRED' }
  $page=$pdf.GetPage(0)
  $stream=New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
  $options=New-Object Windows.Data.Pdf.PdfPageRenderOptions
  $options.DestinationWidth=1190; $options.DestinationHeight=1684
  Wait-Action ($page.RenderToStreamAsync($stream,$options))
  $reader=New-Object Windows.Storage.Streams.DataReader($stream.GetInputStreamAt(0))
  $size=[uint32]$stream.Size
  $loaded=Wait-Operation ($reader.LoadAsync($size)) ([uint32])
  if ($loaded -ne $size -or $size -gt 8388608) { throw 'PDF_RASTER_BOUND_REQUIRED' }
  $bytes=New-Object byte[] $size; $reader.ReadBytes($bytes)
  [System.IO.File]::WriteAllBytes((Join-Path $outputRoot "fictional-$id-approved.png"),$bytes)
  $reader.Dispose(); $stream.Dispose(); $page.Dispose()
}
Write-Output 'WINDOWS_NATIVE_PDF_READER_RENDERED_THREE_FICTIONAL_DOCUMENTS_NO_PHYSICAL_PRINT'
