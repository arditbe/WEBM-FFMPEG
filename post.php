<?php
session_start();
include(''); // Adjust path if needed
include('');  // Adjust path if needed


if (!isset($_SESSION['username'])) {
    header("Location: login.html");
    exit();
}

$username = $_SESSION['username'];

$targetDir = "uploads/@" . preg_replace('/[^a-zA-Z0-9_\-]/','_', $username) . "/";
if (!is_dir($targetDir)) {
    if (!mkdir($targetDir, 0777, true)) {
        die("Failed to create user directory.");
    }
}

$tableName = "uploads";
$errorMsg = "";

// helpers
function safe_basename($s) {
    return preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $s);
}
function ffmpeg_available() {

    $out = null;
    $rc = null;
    exec('ffmpeg -version 2>&1', $out, $rc);
    return ($rc === 0);
}
function run_cmd($cmd, &$output = null, &$return_var = null) {
    exec($cmd . ' 2>&1', $output, $return_var);
    return ($return_var === 0);
}


set_time_limit(0);
ini_set('max_execution_time', '0');

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $description = isset($_POST['description']) 
        ? mysqli_real_escape_string($database, $_POST['description']) 
        : '';


    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $fileName      = $_FILES['image']['name'];
        $fileTmp       = $_FILES['image']['tmp_name'];
        $fileSize      = $_FILES['image']['size'];
        $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

        if (!in_array($fileExtension, $allowedExtensions)) {
            $errorMsg = "Invalid file type. Please upload a valid image.";
        } elseif ($fileSize > 10000000) {
            $errorMsg = "File is too large. Please upload an image smaller than 10MB.";
        } else {
            $timestamp = time();
            $safeBase = '@' . safe_basename($username) . '-' . $timestamp;
            $origFileName = $safeBase . '.' . $fileExtension;
            $tempPath = $targetDir . $origFileName;

            if (!move_uploaded_file($fileTmp, $tempPath)) {
                echo "Error moving uploaded file. Please try again.";
                exit();
            }


            $webpFileName = $safeBase . '.webp';
            $webpPath = $targetDir . $webpFileName;
            $finalPath = $tempPath;

     
            if (in_array($fileExtension, ['jpg','jpeg','png']) && function_exists('imagewebp')) {
                $quality = 80;
                $srcImg = false;
                if ($fileExtension === 'png') $srcImg = @imagecreatefrompng($tempPath);
                else $srcImg = @imagecreatefromjpeg($tempPath);

                if ($srcImg !== false) {
                    $w = imagesx($srcImg);
                    $h = imagesy($srcImg);
                    $trueColor = imagecreatetruecolor($w, $h);
                    imagealphablending($trueColor, false);
                    imagesavealpha($trueColor, true);
                    $transparent = imagecolorallocatealpha($trueColor, 0,0,0,127);
                    imagefilledrectangle($trueColor, 0, 0, $w, $h, $transparent);
                    imagecopy($trueColor, $srcImg, 0, 0, 0, 0, $w, $h);

                    if (@imagewebp($trueColor, $webpPath, $quality)) {
                        $finalPath = $webpPath;
                        imagedestroy($trueColor);
                        imagedestroy($srcImg);
                        @unlink($tempPath);
                    } else {
                        imagedestroy($trueColor);
                        imagedestroy($srcImg);
                    }
                }
            } elseif ($fileExtension === 'webp') {
   
                if (@rename($tempPath, $webpPath)) $finalPath = $webpPath;
            }

    
            $stmt = $database->prepare("INSERT INTO $tableName (username, photopath, type, description) VALUES (?, ?, 'image', ?)");
            if ($stmt) {
                $stmt->bind_param("sss", $username, $finalPath, $description);
                if ($stmt->execute()) {
                    echo "success";
                    exit();
                } else {
                    echo "Error inserting photo record: " . $stmt->error;
                    exit();
                }
            } else {
                echo "DB prepare failed: " . $database->error;
                exit();
            }
        }
    }

    elseif (isset($_FILES['video']) && $_FILES['video']['error'] !== UPLOAD_ERR_NO_FILE) {
        $fileName      = $_FILES['video']['name'];
        $fileTmp       = $_FILES['video']['tmp_name'];
        $fileSize      = $_FILES['video']['size'];
        $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowedVideoExtensions = ['mp4', 'mov', 'avi', 'mkv', 'webm', 'ogg', 'flv'];

        if (!in_array($fileExtension, $allowedVideoExtensions)) {
            $errorMsg = "Invalid file type. Please upload a valid video.";
        } elseif ($fileSize > 500000000) {
            $errorMsg = "File is too large. Please upload a video smaller than 500MB.";
        } else {
            $timestamp = time();
            $safeBase = '@' . safe_basename($username) . '-' . $timestamp;
            $origFileName = $safeBase . '.' . $fileExtension;
            $incomingPath = $targetDir . $origFileName;

            if (!move_uploaded_file($fileTmp, $incomingPath)) {
                echo "Error moving uploaded video file. Please try again.";
                exit();
            }

            $mp4Name = $safeBase . '.mp4';
            $mp4Path = $targetDir . $mp4Name;
            $webmName = $safeBase . '.webm';
            $webmPath = $targetDir . $webmName;
            $thumbName = $safeBase . '.jpg';
            $thumbPath = $targetDir . $thumbName;

            $ffmpeg_ok = ffmpeg_available();
            $conversionSuccess = false;
            $createdWebm = false;

            if ($ffmpeg_ok) {
             
                $mp4_cmd = 'ffmpeg -y -i ' . escapeshellarg($incomingPath) .
                           ' -c:v libx264 -preset veryfast -crf 23 -c:a aac -b:a 128k -movflags +faststart ' .
                           escapeshellarg($mp4Path);
                $out = $rc = null;
                $mp4_ok = run_cmd($mp4_cmd, $out, $rc);

          
                $webm_ok = false;
                if ($mp4_ok) {
               
                    $webm_cmd = 'ffmpeg -y -i ' . escapeshellarg($incomingPath) .
                                ' -c:v libvpx-vp9 -b:v 0 -crf 30 -c:a libopus ' . escapeshellarg($webmPath);
                    $out2 = $rc2 = null;
                    $webm_ok = run_cmd($webm_cmd, $out2, $rc2);
                    if ($webm_ok) $createdWebm = true;
                }

                if ($mp4_ok) {
                    $thumb_cmd = 'ffmpeg -y -i ' . escapeshellarg($mp4Path) .
                                 ' -ss 00:00:01 -vframes 1 -q:v 2 ' . escapeshellarg($thumbPath);
                    $thumb_out = $thumb_rc = null;
                    run_cmd($thumb_cmd, $thumb_out, $thumb_rc);
                }

                if ($mp4_ok) {
          
                    @unlink($incomingPath);
                    $finalPath = $mp4Path; 
                    $conversionSuccess = true;
                } else {
                 
                    $finalPath = $incomingPath;
                    $conversionSuccess = false;
                }
            } else {
              
                $finalPath = $incomingPath;
            }

   
            $stmt = $database->prepare("INSERT INTO $tableName (username, photopath, type, description) VALUES (?, ?, 'video', ?)");
            if ($stmt) {
                $stmt->bind_param("sss", $username, $finalPath, $description);
                if (!$stmt->execute()) {
                 
                    if (isset($mp4Path) && file_exists($mp4Path)) @unlink($mp4Path);
                    if (isset($webmPath) && file_exists($webmPath)) @unlink($webmPath);
                    if (isset($thumbPath) && file_exists($thumbPath)) @unlink($thumbPath);
                    echo "Error inserting video record: " . $stmt->error;
                    exit();
                }
                $stmt->close();
            } else {
                echo "DB prepare failed: " . $database->error;
                exit();
            }

        
            if (!empty($createdWebm) && file_exists($webmPath)) {
                $stmt2 = $database->prepare("INSERT INTO $tableName (username, photopath, type, description) VALUES (?, ?, 'video_webm', ?)");
                if ($stmt2) {
                    $descWebm = $description . " (webm auto)";
                    $stmt2->bind_param("sss", $username, $webmPath, $descWebm);
                    $stmt2->execute();
                    $stmt2->close();
                }
            }
            if (file_exists($thumbPath)) {
                $stmt3 = $database->prepare("INSERT INTO $tableName (username, photopath, type, description) VALUES (?, ?, 'thumbnail', ?)");
                if ($stmt3) {
                    $descThumb = $description . " (thumb)";
                    $stmt3->bind_param("sss", $username, $thumbPath, $descThumb);
                    $stmt3->execute();
                    $stmt3->close();
                }
            }

            echo "success";
            exit();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <style>
    html, body {
      margin: 0;
      padding: env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left);
      background-color: #150610 !important;
      height: 100%;
      overflow: hidden;
      touch-action: none;
      overscroll-behavior: none;
    }
    .error-message { color: #c00; margin:10px; }
    #progressContainer { display:none; margin-top:10px; }
  </style>
  <link rel="stylesheet" href="styling/post.css">
  <title>RomaConnect • Share a Post</title>
  <link rel="icon" href="../icon/logo.webp">
</head>
<body>

<?php if (!empty($errorMsg)): ?>
  <div class="error-message"><?php echo htmlspecialchars($errorMsg); ?></div>
<?php endif; ?>


<div id="slide1" class="slide visible">
  <nav>
    <a href="myprofile.php"><img src="../icon/back.webp" alt="Back"></a>
  </nav>
  <h2><?php echo t('share_post')?></h2>
  <div class="upload-options">
    <label class="upload-button" for="photoInput">
      <img src="../icon/gallery.webp" alt="Photo"><span><?php echo t('photo')?></span>
      <input id="photoInput" type="file" accept="image/*" style="display:none">
    </label>
    <label class="upload-button" for="videoInput">
      <img src="../icon/video-camera-alt.webp" alt="Video"><span><?php echo t('video')?></span>
      <input id="videoInput" type="file" accept="video/*" style="display:none">
    </label>
  </div>
  <p><?php echo t('select_option_to_upload_post')?></p>
</div>

<div id="slide2" class="slide">
  <nav>
    <button id="backBtn"><img src="../icon/back.webp" alt="Back"></button>
  </nav>
  <h1><?php echo t('edit_share')?></h1>
  <div class="preview-container">
    <img id="previewImage" src="" alt="Image Preview" style="display:none; max-width:100%;">
    <div id="customVideoPlayer" style="display:none;">
      <video id="customVideo" playsinline webkit-playsinline controls style="max-width:100%;"></video>
    </div>
    <textarea id="descriptionInput" name="description" placeholder="Write a description..."></textarea>
  </div>

  <form id="uploadForm" method="POST" enctype="multipart/form-data">
    <input type="file" name="image" id="realFileInput" style="display:none;">
    <button type="submit" class="share-button"><?php echo t('post_now')?></button>
  </form>

  <div id="progressContainer">
    <progress id="progressBar" value="0" max="100"></progress>
    <div id="progressPercent">0%</div>
  </div>
</div>

<canvas id="filterCanvas" style="display:none;"></canvas>

<script>
const slide1 = document.getElementById('slide1');
const slide2 = document.getElementById('slide2');
const photoInput = document.getElementById('photoInput');
const videoInput = document.getElementById('videoInput');
const realInput = document.getElementById('realFileInput');
const previewImage = document.getElementById('previewImage');
const customVideo = document.getElementById('customVideo');
const videoPlayer = document.getElementById('customVideoPlayer');
const backBtn = document.getElementById('backBtn');
const uploadForm = document.getElementById('uploadForm');
const progressBar = document.getElementById('progressBar');
const progressPct = document.getElementById('progressPercent');
const progressCont = document.getElementById('progressContainer');
const filterCanvas = document.getElementById('filterCanvas');

let uploadType = 'photo';
let currentFilter = 'none';

photoInput.addEventListener('change', e => {
  const file = e.target.files[0];
  if(!file) return;
  uploadType = 'photo';
  realInput.name = 'image';
  realInput.files = e.target.files;
  const reader = new FileReader();
  reader.onload = ev => {
    previewImage.src = ev.target.result;
    previewImage.style.display = 'block';
    videoPlayer.style.display = 'none';
  };
  reader.readAsDataURL(file);
  slide1.classList.remove('visible');
  slide2.classList.add('visible');
});

videoInput.addEventListener('change', e => {
  const file = e.target.files[0];
  if(!file) return;
  uploadType = 'video';
  realInput.name = 'video';
  realInput.files = e.target.files;
  customVideo.src = URL.createObjectURL(file);
  videoPlayer.style.display = 'block';
  previewImage.style.display = 'none';
  slide1.classList.remove('visible');
  slide2.classList.add('visible');
});

backBtn.addEventListener('click', e => {
  e.preventDefault();
  photoInput.value = videoInput.value = realInput.value = '';
  previewImage.style.display = customVideo.src = '';
  progressCont.style.display = 'none';
  progressBar.value = 0;
  progressPct.textContent = '0%';
  slide2.classList.remove('visible');
  slide1.classList.add('visible');
});

uploadForm.addEventListener('submit', e => {
  e.preventDefault();
  if (uploadType === 'photo') {
    const img = new Image();
    img.src = previewImage.src;
    img.onload = () => {
      const MAX_DIM = 1080;
      let [w,h] = [img.naturalWidth, img.naturalHeight];
      if (w>h && w>MAX_DIM) { h*=MAX_DIM/w; w=MAX_DIM; }
      else if(h>w && h>MAX_DIM) { w*=MAX_DIM/h; h=MAX_DIM; }
      filterCanvas.width=w; filterCanvas.height=h;
      const ctx = filterCanvas.getContext('2d');
      ctx.filter = currentFilter;
      ctx.drawImage(img,0,0,w,h);


      filterCanvas.toBlob(blob=>{
        const fd = new FormData();

        fd.append('image',blob,'compressed_'+Date.now()+'.webp');
        sendData(fd);
      },'image/webp',0.85);
    };
    img.onerror = ()=>alert("Image processing failed.");
  } else {
    const fd = new FormData();
    fd.append('video', realInput.files[0]);
    sendData(fd);
  }
});

function sendData(fd) {
  const desc = document.getElementById('descriptionInput').value;
  fd.append('description',desc);
  const xhr = new XMLHttpRequest();
  xhr.open('POST','',true);
  xhr.upload.onprogress = e=>{
    if(e.lengthComputable){
      const pct=Math.round(e.loaded/e.total*100);
      progressBar.value=pct;
      progressPct.textContent=pct+'%';
      progressCont.style.display='block';
    }
  };
  xhr.onload = ()=>{
    if(xhr.status===200 && xhr.responseText.trim()==='success'){
      window.location.href='myprofile.php';
    } else {
      alert('Upload error: '+xhr.responseText);
    }
  };
  xhr.send(fd);
}
</script>
</body>
</html>
